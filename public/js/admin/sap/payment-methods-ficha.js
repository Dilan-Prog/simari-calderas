/*
 * Métodos de Pago v2 — Ficha Ver / Crear / Editar. Los campos se mandan por su nombre (con puntos = anidado); las reglas
 * viven en el servidor (FichaController::check) y sus errores se pintan junto a cada campo y en su pestaña.
 */
(function () {
    'use strict';
    var C = window.PAYMENT_METHOD_FICHA;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;
    var $ = function (id) { return document.getElementById(id); };
    var form = $('pmForm');
    var EDITING = C.mode !== 'ver';
    var fields = EDITING ? Array.prototype.slice.call(form.querySelectorAll('[name]')) : [];
    var byName = {};
    fields.forEach(function (f) { byName[f.name] = f; });

    // ---------- estado ----------
    function get(f) { return f.type === 'checkbox' ? f.checked : f.value; }
    function read() { return JSON.stringify(fields.map(get)); }
    function write(json) {
        JSON.parse(json).forEach(function (v, i) {
            var f = fields[i];
            if (get(f) === v) return;
            if (f.type === 'checkbox') f.checked = v; else f.value = v;
            if (f.tagName === 'SELECT') f.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }
    var base = read(), past = [], future = [], last = base, timer = null, restoring = false;
    function isDirty() { return EDITING && read() !== base; }

    function paint() {
        form.querySelectorAll('.pvf-sw').forEach(function (b) {
            var on = b.parentNode.querySelector('input[type=checkbox]').checked;
            b.setAttribute('aria-checked', on ? 'true' : 'false');
            b.querySelector('[data-sw-label]').textContent = b.getAttribute(on ? 'data-on' : 'data-off');
        });
        var type = byName.type.value, active = byName.is_active.checked, tone = C.tones[active ? 'ok' : 'neu'];
        form.querySelectorAll('[data-for-type]').forEach(function (s) { s.hidden = s.getAttribute('data-for-type').split(' ').indexOf(type) < 0; });
        document.querySelector('[data-h-type]').textContent = C.types[type].toUpperCase();
        document.querySelector('[data-h-name]').textContent = byName.name.value.trim() || 'Nuevo método de pago';
        var pill = document.querySelector('[data-h-status]');
        pill.style.color = tone[0]; pill.style.background = tone[1];
        pill.querySelector('.pvf-pill__dot').style.background = tone[2];
        pill.querySelector('[data-text]').textContent = active ? 'Activo' : 'Inactivo';
    }
    function paintHistory() { SAP.actions.setEnabled('undo', past.length > 0); SAP.actions.setEnabled('redo', future.length > 0); }
    function commit() {
        clearTimeout(timer);
        var s = read();
        if (s === last) return;
        past.push(last); future = []; last = s; paintHistory();
    }
    function onChange() {
        if (restoring) return;
        paint();
        var d = isDirty();
        if (SAP.dirty) SAP.dirty.set(d);
        if ($('pmEditSub')) $('pmEditSub').textContent = d ? 'Cambios sin guardar' : 'Sin cambios todavía';
        clearTimeout(timer);
        timer = setTimeout(commit, 350);
    }
    function step(from, to, text) {
        commit();
        if (!from.length) return;
        to.push(last); last = from.pop();
        restoring = true; write(last); restoring = false;
        onChange(); paintHistory(); SAP.status(text, 'info');
    }
    if (EDITING) {
        form.addEventListener('input', onChange);
        form.addEventListener('change', onChange);
        form.addEventListener('click', function (e) {
            var b = e.target.closest('.pvf-sw');
            if (!b) return;
            e.preventDefault();
            var box = b.parentNode.querySelector('input[type=checkbox]');
            box.checked = !box.checked;
            onChange();
        });
    }

    // ---------- avisos y errores ----------
    var firstBad = null;
    function show(ok, text) {
        $('pmOk').hidden = !ok; $('pmErr').hidden = ok; $('pmErrGo').hidden = ok || !firstBad;
        $(ok ? 'pmOkText' : 'pmErrText').textContent = text;
        SAP.status(text, ok ? 'ok' : 'bad');
    }
    function paintErrors(errors) {
        firstBad = null;
        form.querySelectorAll('.pvf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        form.querySelectorAll('.pvf-f__msg').forEach(function (m) { m.hidden = true; });
        document.querySelectorAll('[data-tab-err]').forEach(function (b) { b.hidden = true; b.textContent = ''; });
        var keys = Object.keys(errors), perTab = {};
        // En el orden de la pantalla, para que «Ir al error» lleve al primero que se ve.
        form.querySelectorAll('[data-field]').forEach(function (box) {
            var e = errors[box.getAttribute('data-field')];
            if (!e) return;
            firstBad = firstBad || box;
            box.classList.add('has-err');
            var m = box.querySelector('.pvf-f__msg');
            if (m) { m.textContent = e[0]; m.hidden = false; }
            var tab = box.closest('[data-sap-tab-panel]').getAttribute('data-sap-tab-panel');
            perTab[tab] = (perTab[tab] || 0) + 1;
        });
        Object.keys(perTab).forEach(function (t) {
            var b = document.querySelector('[data-sap-tab="' + t + '"] [data-tab-err]');
            b.textContent = perTab[t]; b.hidden = false;
        });
        var first = firstBad ? errors[firstBad.getAttribute('data-field')][0] : errors[keys[0]][0];
        show(false, 'No se guardó: ' + first + (keys.length > 1 ? ' (y ' + (keys.length - 1) + ' más)' : ''));
        goError();
    }
    function goError() {
        if (!firstBad) return;
        SAP.tabs.show(firstBad.closest('[data-sap-tab-panel]').getAttribute('data-sap-tab-panel'));
        firstBad.scrollIntoView({ block: 'center', behavior: 'smooth' });
        var i = firstBad.querySelector('input:not([type=hidden]):not([hidden]),textarea,button');
        if (i) i.focus({ preventScroll: true });
    }
    $('pmErrGo').addEventListener('click', goError);

    // ---------- guardar ----------
    function payload() {
        var out = { channels: [], details: { msi: [] } };
        fields.forEach(function (f) {
            var p = f.name.split('.'), v = get(f);
            if (p[0] === 'channels') { if (v) out.channels.push(p[1]); }
            else if (p[1] === 'msi') { if (v) out.details.msi.push(+p[2]); }
            else if (p.length === 2) out[p[0]][p[1]] = v;
            else out[f.name] = v;
        });
        return out;
    }
    var busy = false;
    function save(another) {
        if (busy || !EDITING) return Promise.resolve(false);
        busy = true;
        SAP.status('Guardando…', 'info');
        return SAP.fetchJson(C.saveUrl, { method: C.mode === 'crear' ? 'POST' : 'PUT', body: payload() }).then(function (r) {
            busy = false;
            if (r.status === 422 && r.data && r.data.errors) { paintErrors(r.data.errors); return false; }
            if (!r.ok) {
                firstBad = null;
                show(false, r.status === 419 ? 'Tu sesión venció: recarga la página e intenta de nuevo.' : 'No se pudo guardar. Intenta de nuevo.');
                return false;
            }
            if (SAP.dirty) SAP.dirty.set(false);
            base = read();
            try { sessionStorage.setItem('pm-saved', r.data.message); } catch (x) {}
            location.href = another ? C.createUrl : r.data.url;
            return true;
        }, function () { busy = false; firstBad = null; show(false, 'Sin conexión: no se guardó.'); return false; });
    }
    try {
        var saved = sessionStorage.getItem('pm-saved');
        sessionStorage.removeItem('pm-saved');
        if (saved) setTimeout(function () { show(true, saved); }, 0);
    } catch (x) {}

    // ---------- barra ----------
    function leave(url) {
        if (!isDirty()) { location.href = url; return; }
        SAP.confirm({ title: '¿Salir sin guardar?', message: 'Se pierden los cambios del método.', confirmLabel: 'Salir sin guardar', cancelLabel: 'Seguir editando', danger: true })
            .then(function (ok) { if (ok) { SAP.dirty.set(false); location.href = url; } });
    }
    if (EDITING) document.querySelectorAll('[data-sap-action="back"][data-sap-href]').forEach(function (b) { b.removeAttribute('data-sap-href'); });
    var parent = C.mode === 'editar' ? C.showUrl : C.listUrl;
    document.addEventListener('sap:action', function (e) {
        switch (e.detail && e.detail.id) {
            case 'save': save(); break;
            case 'save-new': save(true); break;
            case 'undo': step(past, future, 'Se deshizo el último cambio'); break;
            case 'redo': step(future, past, 'Se rehízo el cambio'); break;
            case 'cancel': case 'back': leave(parent); break;
            case 'refresh': location.reload(); break;
            case 'print': window.print(); break;
            case 'delete':
                window.PaymentMethodsDelete.open({ ids: [C.id], onDone: function (res) {
                    if (res.deleted.length) location.href = C.listUrl; else location.reload();
                } });
                break;
        }
    });
    if (EDITING) {
        if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !e.defaultPrevented && !document.querySelector('.sap-backdrop')) { e.preventDefault(); SAP.actions.trigger('cancel'); }
        });
        paint();
    }
    if (SAP.statusHint) SAP.statusHint(EDITING ? 'Los campos con * son obligatorios · Guardar (Ctrl+S)' : 'Ficha en modo ver · Editar (Ctrl+E) para cambiar datos');
})();
