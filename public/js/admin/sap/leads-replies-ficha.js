/*
 * Respuestas rápidas v2 — Ficha Ver / Crear / Editar (VentasCRM-leads-inbox--respuestas-rapidas.dc.html; mismo
 * motor que clients-ficha.js y pipelines-ficha.js). Respuesta: Texto del botón, Mensaje (con variables),
 * WhatsApp API (Meta), WhatsApp QR, Correo, Estado y Orden. Validaciones con los textos del diseño (M.validate),
 * Guardar manda {name, body, channels[], sort_order, is_active} (JSON); Deshacer / Rehacer por instantáneas;
 * Vista previa «Compositor de la bandeja» con las variables de un lead real; Copiar (Crear ?copiar=) y Eliminar
 * (LeadsRepliesDelete). Salir con cambios: modal propio «Tienes cambios sin guardar» (SAP.confirmLeave).
 */
(function () {
    'use strict';
    var C = window.LEADS_REPLIES_FICHA;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;

    var $ = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var hhmm = function () { var d = new Date(); return d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0'); };
    var MODE = C.mode;
    var EDITING = MODE !== 'ver';
    var form = $('rrfForm');
    var SWITCHES = ['chWaApi', 'chWaQr', 'chEmail', 'active'];
    var CH = [['chWaApi', 'wa_api', 'WhatsApp API'], ['chWaQr', 'wa_qr', 'WhatsApp QR'], ['chEmail', 'email', 'Correo']];
    var VAR_RE = /\{(nombre|primer_nombre|empresa|negocio)\}/g;
    function S(v) { return v === undefined || v === null || v === true || v === false ? '' : String(v); }
    function fieldBox(k) { return form && form.querySelector('.rrf-f[data-field="' + k + '"]'); }

    // ---------- estado ----------
    var vals = {
        name: S(C.values.name), body: S(C.values.body), chWaApi: !!C.values.chWaApi, chWaQr: !!C.values.chWaQr,
        chEmail: !!C.values.chEmail, order: S(C.values.order), active: !!C.values.active
    };
    function read() { return Object.assign({}, vals); }
    function key(v) { return JSON.stringify([v.name.trim(), v.body.trim(), v.chWaApi, v.chWaQr, v.chEmail, v.order.trim(), v.active]); }
    function write(v) { vals = Object.assign({}, v); paint(); afterChange(true); }
    function chText(v) { return CH.filter(function (c) { return v[c[0]]; }).map(function (c) { return c[2]; }).join(', '); }

    function setSwitch(k, on) {
        var b = $('fld-' + k);
        if (!b) return;
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        var l = b.querySelector('[data-sw-label]');
        if (l) l.textContent = on ? b.getAttribute('data-on') : b.getAttribute('data-off');
    }
    function paint() {
        ['name', 'body', 'order'].forEach(function (k) { var i = $('fld-' + k); if (i && i.value !== vals[k]) i.value = vals[k]; });
        SWITCHES.forEach(function (k) { setSwitch(k, vals[k]); });
        paintHeader();
    }
    if (EDITING && form) {
        ['name', 'body', 'order'].forEach(function (k) {
            var i = $('fld-' + k);
            if (i) i.addEventListener('input', function () { vals[k] = i.value; afterChange(); });
        });
        SWITCHES.forEach(function (k) {
            var b = $('fld-' + k);
            if (b) b.addEventListener('click', function () { vals[k] = !vals[k]; setSwitch(k, vals[k]); afterChange(); });
        });
    }

    // ---------- encabezado (M.head del diseño) ----------
    function set(id, t) { var e = $(id); if (e) e.textContent = t; }
    function paintHeader() {
        set('rrfHeadTitle', vals.name.trim() || 'Nueva respuesta rápida');
        set('rrfHeadOrder', vals.order.trim() || 'al final');
        set('rrfHeadCh', chText(vals) || '—');
        set('rrfNumChars', String(vals.body.length));
        set('rrfNumVars', String((vals.body.match(VAR_RE) || []).length));
        if (MODE !== 'crear') {
            var pill = $('rrfHeadStatus');
            if (pill) {
                var t = C.tones[vals.active ? 'ok' : 'neu'];
                pill.style.color = t[0]; pill.style.background = t[1];
                var d = pill.querySelector('.rrf-pill__dot'); if (d) d.style.background = t[2];
                var tx = pill.querySelector('[data-text]'); if (tx) tx.textContent = vals.active ? 'Activa' : 'Inactiva';
            }
        }
    }
    /** Crear: AVANCE por pestaña con obligatorios (solo Respuesta: Texto del botón y Mensaje). */
    function paintProgress() {
        if (MODE !== 'crear') return;
        var miss = [];
        if (!vals.name.trim()) miss.push('Texto del botón');
        if (!vals.body.trim()) miss.push('Mensaje');
        var errN = errors.filter(function (e) { return e.tab === 'respuesta'; }).length;
        var ok = !miss.length && !errN;
        var seg = document.querySelector('#rrfProg [data-seg="respuesta"]');
        if (seg) { seg.classList.toggle('is-done', ok); seg.title = C.tabNames.respuesta + (ok ? ': completa' : ': faltan obligatorios'); }
        var done = document.querySelector('[data-sap-tab="respuesta"] [data-tab-done]');
        var dot = document.querySelector('[data-sap-tab="respuesta"] [data-tab-dot]');
        if (done) done.hidden = !ok;
        if (dot) { dot.hidden = !miss.length || errN > 0; dot.title = miss.length ? 'Faltan: ' + miss.join(', ') : ''; dot.setAttribute('aria-label', dot.title || 'Pendiente'); }
        set('rrfProgText', (ok ? 1 : 0) + ' de 1');
        var r = $('rrfProgRight'); if (r) { r.textContent = ok ? 'Listo para guardar' : 'Faltan 1'; r.classList.toggle('is-done', ok); }
    }

    // ---------- validación (mensajes de M.validate) ----------
    var errors = [];
    var errIdx = 0;
    function validate() {
        var e = [];
        var n = vals.name, b = vals.body, o = vals.order.trim();
        if (n.trim() === '') e.push({ k: 'name', tab: 'respuesta', msg: 'El texto del botón es obligatorio.' });
        if (n.length > 60) e.push({ k: 'name', tab: 'respuesta', msg: 'El texto del botón admite hasta 60 caracteres.' });
        if (b.trim() === '') e.push({ k: 'body', tab: 'respuesta', msg: 'El mensaje es obligatorio.' });
        if (b.length > 4000) e.push({ k: 'body', tab: 'respuesta', msg: 'El mensaje admite hasta 4000 caracteres.' });
        if (!vals.chWaApi && !vals.chWaQr && !vals.chEmail) e.push({ k: 'chWaApi', tab: 'respuesta', msg: 'Elige al menos un canal donde estará activa.' });
        if (o && !/^\d+$/.test(o)) e.push({ k: 'order', tab: 'respuesta', msg: 'El orden debe ser un número entero de 0 o más.' });
        return e;
    }
    function paintErrors() {
        if (!form) return;
        form.querySelectorAll('.rrf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        form.querySelectorAll('.rrf-f__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
        form.querySelectorAll('[aria-invalid]').forEach(function (i) { i.removeAttribute('aria-invalid'); });
        errors.forEach(function (er) {
            var f = fieldBox(er.k);
            if (!f) return;
            f.classList.add('has-err');
            var inp = $('fld-' + er.k); if (inp) inp.setAttribute('aria-invalid', 'true');
            var m = $('msg-' + er.k);
            if (m && !m.textContent) { m.textContent = er.msg; m.hidden = false; }
        });
        Object.keys(C.tabNames).forEach(function (slug) {
            var b = document.querySelector('[data-sap-tab="' + slug + '"] [data-tab-err]');
            if (!b) return;
            var n = errors.filter(function (x) { return x.tab === slug; }).length;
            b.hidden = !n; b.textContent = n || '';
            b.setAttribute('aria-label', n + (n === 1 ? ' error' : ' errores'));
        });
        var box = $('rrfErr');
        if (!box) return;
        if (!errors.length) { box.hidden = true; return; }
        $('rrfErrText').textContent = errors.length === 1
            ? 'No se guardó: 1 error en la pestaña ' + C.tabNames[errors[0].tab] + ' — ' + errors[0].msg
            : 'No se guardó: ' + errors.length + ' errores en ' + C.tabNames.respuesta + '. Guardar revisa todas las pestañas.';
        $('rrfErrNext').hidden = errors.length < 2;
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
        var inp = f.querySelector('input:not([type=hidden]),textarea,button');
        if (inp) try { inp.focus({ preventScroll: true }); } catch (x) {}
        f.classList.add('is-flash');
        setTimeout(function () { f.classList.remove('is-flash'); }, 1600);
    }
    var goBtn = $('rrfErrGo'); if (goBtn) goBtn.addEventListener('click', function () { goError(errIdx); });
    var nextBtn = $('rrfErrNext'); if (nextBtn) nextBtn.addEventListener('click', function () { goError(errIdx + 1); });

    // ---------- cambios, deshacer / rehacer ----------
    var baseKey = key(read());
    var past = [], future = [], lastSnap = JSON.stringify(read()), tSnap = null;
    function isDirty() { return EDITING && key(read()) !== baseKey; }
    function afterChange(fromHistory) {
        if (!EDITING) return;
        if (errors.length) { errors = validate(); paintErrors(); }
        paintHeader();
        paintProgress();
        var d = isDirty();
        if (SAP.dirty) SAP.dirty.set(d);
        var sub = $('rrfEditSub');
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
        var o = vals.order.trim();
        return {
            name: vals.name.trim(), body: vals.body.trim(),
            channels: CH.filter(function (c) { return vals[c[0]]; }).map(function (c) { return c[1]; }),
            sort_order: o === '' ? null : +o, is_active: vals.active
        };
    }
    var saving = false;
    function save(opts) {
        opts = opts || {};
        if (saving || !EDITING) return Promise.resolve(false);
        errors = validate();
        paintErrors(); paintProgress();
        if (errors.length) {
            $('rrfOk').hidden = true;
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
                var map = { name: 'name', body: 'body', channels: 'chWaApi', sort_order: 'order', is_active: 'active' };
                Object.keys(r.data.errors || {}).forEach(function (k) {
                    var base = k.split('.')[0];
                    if (map[base]) errors.push({ k: map[base], tab: 'respuesta', msg: r.data.errors[k][0] });
                    else other.push(r.data.errors[k][0]);
                });
                paintErrors(); paintProgress();
                if (errors.length) goError(0);
                SAP.status(other.length ? 'No se guardó: ' + other[0] : 'No se guardó: corrige los campos marcados', 'bad');
                return false;
            }
            if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo guardar la respuesta rápida.', 'bad'); return false; }
            var d = r.data;
            if (SAP.dirty) SAP.dirty.set(false);
            baseKey = key(read());
            if (isNew && opts.another) {
                try { sessionStorage.setItem('rrf-saved', JSON.stringify({ id: null, text: 'Respuesta rápida creada: «' + d.name + '» · ' + hhmm(), url: d.url })); } catch (x) {}
                location.href = C.createUrl;
                return true;
            }
            try { sessionStorage.setItem('rrf-saved', JSON.stringify({ id: d.id, text: (isNew ? 'Respuesta rápida creada: «' : 'Respuesta rápida guardada: «') + d.name + '» · ' + hhmm() })); } catch (x) {}
            location.href = isNew ? d.url : C.editUrl;
            return true;
        }, function () { saving = false; SAP.status('Sin conexión: no se guardó.', 'bad'); return false; });
    }
    function showOk(text, url, other) {
        var box = $('rrfOk'); if (!box) return;
        $('rrfOkText').textContent = text;
        var ver = $('rrfOkVer');
        ver.hidden = !url; ver.onclick = function () { location.href = url; };
        var otro = $('rrfOkOtro');
        otro.hidden = !other; otro.onclick = function () { location.href = C.createUrl; };
        box.hidden = false;
        $('rrfErr').hidden = true;
    }
    try {
        var saved = JSON.parse(sessionStorage.getItem('rrf-saved') || 'null');
        if (saved && (saved.id === C.id || (saved.id === null && MODE === 'crear'))) {
            sessionStorage.removeItem('rrf-saved');
            if (saved.id === null) showOk(saved.text, saved.url, false);
            else showOk(saved.text, MODE === 'editar' ? C.showUrl : null, MODE === 'ver' && C.canEdit);
            setTimeout(function () { SAP.status(saved.text, 'ok'); }, 0);
        }
    } catch (x) {}

    // ---------- salir / cancelar ----------
    var LEAVE = { title: 'Tienes cambios sin guardar', message: 'Si sales ahora se pierden los cambios de la respuesta rápida. Guárdalos antes con «Guardar» o sigue editando.' };
    if (SAP.dirty && SAP.dirty.onLeave) SAP.dirty.onLeave(function () { return isDirty() ? LEAVE : null; });
    function askLeave() {
        if (SAP.confirmLeave) return SAP.confirmLeave(LEAVE);
        return SAP.confirm({ title: LEAVE.title, message: LEAVE.message, confirmLabel: 'Salir sin guardar', cancelLabel: 'Seguir editando', danger: true });
    }
    function leave(url) {
        if (!isDirty()) { location.href = url; return; }
        askLeave().then(function (ok) { if (ok) { if (SAP.dirty) SAP.dirty.set(false); location.href = url; } });
    }
    if (EDITING) {
        ['view', 'back', 'search', 'create'].forEach(function (id) {
            document.querySelectorAll('[data-sap-action="' + id + '"][data-sap-href]').forEach(function (b) {
                b.setAttribute('data-rrf-href', b.getAttribute('data-sap-href'));
                b.removeAttribute('data-sap-href');
            });
        });
    }
    function hrefOf(id) { var b = document.querySelector('[data-sap-action="' + id + '"]'); return b && (b.getAttribute('data-rrf-href') || b.getAttribute('data-sap-href')); }

    // ---------- Copiar, Eliminar, Vista previa ----------
    function copy() { if (C.id) leave(C.createUrl + '?copiar=' + encodeURIComponent(C.id)); }
    function openDelete() {
        if (!C.id) return;
        if (!window.LeadsRepliesDelete) { SAP.status('El diálogo Eliminar no está disponible.', 'warn'); return; }
        window.LeadsRepliesDelete.open({
            ids: [C.id],
            onDone: function (res) {
                if (res && res.deleted && res.deleted.length) { location.href = C.listUrl; return; }
                setTimeout(function () { location.reload(); }, 50);
            }
        });
    }
    function fill(text) {
        var out = String(text || '');
        Object.keys(C.vars || {}).forEach(function (k) { out = out.split(k).join(C.vars[k]); });
        return out;
    }
    /** Vista previa «Compositor de la bandeja» (M.preview): botón, mensaje con las variables reemplazadas y canales. */
    function openPreview() {
        var o = vals.order.trim();
        var cards = [['WhatsApp API', vals.chWaApi ? 'Sí' : 'No', '#e6f4ea'], ['WhatsApp QR', vals.chWaQr ? 'Sí' : 'No', '#e8effd'], ['Correo', vals.chEmail ? 'Sí' : 'No', '#ffedd5'], ['Orden', o || '—', '#fef3c7']];
        var wrap = document.createElement('div');
        wrap.className = 'rrf-pv';
        wrap.innerHTML = '<div class="rrf-pv__stage"><div class="rrf-pv__win">' +
            '<div class="rrf-pv__bar"><span class="rrf-pv__b"></span><span class="rrf-pv__b"></span><span class="rrf-pv__url">panel › bandeja-de-leads › respuestas-rapidas</span></div>' +
            '<div class="rrf-pv__body"><img src="/images/logo/logo_SVG.svg" alt="Equiterm Industries" class="rrf-pv__logo" onerror="this.style.display=\'none\'">' +
            '<span class="rrf-pv__eyebrow">BOTÓN › ' + esc((vals.name.trim() || 'NUEVA').toUpperCase()) + '</span>' +
            '<span class="rrf-pv__title">' + esc(vals.name.trim() || 'Nueva respuesta rápida') + '</span>' +
            '<span class="rrf-pv__text">' + esc(fill(vals.body) || 'Escribe el mensaje para ver cómo queda.') + '</span>' +
            '<div class="rrf-pv__cards">' + cards.map(function (c) {
                return '<div class="rrf-pv__card"><span class="rrf-pv__tint" style="background:' + c[2] + '"></span><span class="rrf-pv__ct">' + esc(c[0]) + '</span><span class="rrf-pv__cs">' + esc(c[1]) + '</span></div>';
            }).join('') + '</div></div></div></div>';
        SAP.dialog.open({
            title: 'Vista previa · Compositor de la bandeja', hint: 'Así se ve en el sitio público', width: 860, className: 'rrf-pv-dlg',
            content: wrap,
            buttons: [
                { id: 'close', label: 'Cerrar' },
                { id: 'open', label: 'Abrir en el sitio', primary: true, onClick: function () { window.open(C.parentUrl, '_blank', 'noopener'); } }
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
            case 'copy': copy(); break;
            case 'refresh': if (isDirty()) askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.reload(); } }); else location.reload(); break;
            case 'print': window.print(); break;
            case 'more': if (e.detail.menuId === 'print') window.print(); break;
            case 'preview': openPreview(); break;
            case 'delete': openDelete(); break;
        }
    });
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(); });
    document.addEventListener('keydown', function (e) {
        if (!EDITING || document.querySelector('.sap-backdrop') || document.querySelector('.rrd-back')) return;
        if (e.key === 'Escape' && SAP.actions) { e.preventDefault(); SAP.actions.trigger('cancel'); }
    });

    // ---------- arranque ----------
    paint();
    paintProgress();
    paintHistory();
    if (EDITING) afterChange(true);
    if (C.openPreview) setTimeout(openPreview, 60);
    if (SAP.statusHint) SAP.statusHint(EDITING ? 'Variables: {nombre}, {primer_nombre}, {empresa}, {negocio} · Guardar (Ctrl+S) revisa todas las pestañas' : 'Ficha en modo ver · Editar (Ctrl+E) para cambiar datos');
})();
