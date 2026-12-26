/*
 * Integraciones v2 — Ficha: Guardar, Probar conexión, Quitar claves, Copiar URL y Enviar prueba.
 * Manda los campos tal cual; una clave secreta vacía significa «conservar la guardada». Las reglas viven en el servidor
 * (FichaController): sus errores se pintan junto a cada campo y en su pestaña.
 */
(function () {
    'use strict';
    var C = window.INTEGRATIONS_FICHA;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;
    var $ = function (id) { return document.getElementById(id); };
    var form = $('iv2Form');
    var fields = C.editing ? Array.prototype.slice.call(form.querySelectorAll('[name]')) : [];
    var busy = false;

    function snapshot() { return JSON.stringify(fields.map(function (f) { return f.value; })); }
    var base = snapshot();
    function isDirty() { return C.editing && snapshot() !== base; }
    function onChange() {
        var d = isDirty();
        if (SAP.dirty) SAP.dirty.set(d);
        $('iv2EditSub').textContent = d ? 'Cambios sin guardar' : 'Sin cambios todavía';
    }
    if (C.editing) { form.addEventListener('input', onChange); form.addEventListener('change', onChange); }

    function show(ok, text) {
        $('iv2Ok').hidden = !ok; $('iv2Err').hidden = ok; $('iv2ErrGo').hidden = true;
        $(ok ? 'iv2OkText' : 'iv2ErrText').textContent = text;
        SAP.status(text, ok ? 'ok' : 'bad');
    }
    function firstError(r) {
        var e = r.data && r.data.errors, k = e && Object.keys(e)[0];
        return k ? e[k][0] : null;
    }
    function failText(r) {
        if (r.status === 419) return 'Tu sesión venció: recarga la página e intenta de nuevo.';
        if (r.status === 429) return 'Demasiados intentos seguidos: espera un minuto.';
        return firstError(r) || 'No se pudo completar. Intenta de nuevo.';
    }

    // ---------- errores por campo ----------
    var firstBad = null;
    function clearErrors() {
        firstBad = null;
        form.querySelectorAll('.pvf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        form.querySelectorAll('.pvf-f__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
        document.querySelectorAll('[data-tab-err]').forEach(function (b) { b.hidden = true; b.textContent = ''; });
    }
    function paintErrors(errors) {
        clearErrors();
        var keys = Object.keys(errors), perTab = {};
        keys.forEach(function (k) {
            var box = form.querySelector('[data-field="' + k + '"]');
            if (!box) return;
            firstBad = firstBad || box;
            box.classList.add('has-err');
            var m = box.querySelector('.pvf-f__msg'); m.textContent = errors[k][0]; m.hidden = false;
            var tab = box.closest('[data-sap-tab-panel]').getAttribute('data-sap-tab-panel');
            perTab[tab] = (perTab[tab] || 0) + 1;
        });
        Object.keys(perTab).forEach(function (t) {
            var b = document.querySelector('[data-sap-tab="' + t + '"] [data-tab-err]');
            if (b) { b.textContent = perTab[t]; b.hidden = false; }
        });
        show(false, 'No se guardó: ' + errors[keys[0]][0] + (keys.length > 1 ? ' (y ' + (keys.length - 1) + ' más)' : ''));
        $('iv2ErrGo').hidden = !firstBad;
        goError();
    }
    function goError() {
        if (!firstBad) return;
        if (SAP.tabs && SAP.tabs.show) SAP.tabs.show(firstBad.closest('[data-sap-tab-panel]').getAttribute('data-sap-tab-panel'));
        firstBad.scrollIntoView({ block: 'center', behavior: 'smooth' });
        var i = firstBad.querySelector('input:not([type=hidden]),textarea,button');
        if (i) i.focus({ preventScroll: true });
    }
    $('iv2ErrGo').addEventListener('click', goError);

    // ---------- guardar ----------
    function payload() {
        var out = {};
        fields.forEach(function (f) {
            var p = f.name.split('.');
            if (p.length === 2) { (out[p[0]] = out[p[0]] || {})[p[1]] = f.value; } else out[f.name] = f.value;
        });
        return out;
    }
    function save() {
        if (busy || !C.editing) return Promise.resolve(false);
        busy = true;
        SAP.status('Guardando…', 'info');
        return SAP.fetchJson(C.urls.update, { method: 'PUT', body: payload() }).then(function (r) {
            busy = false;
            if (r.status === 422 && r.data && r.data.errors) { paintErrors(r.data.errors); return false; }
            if (!r.ok) { show(false, failText(r)); return false; }
            leaveWith(r.data.message, r.data.url);
            return true;
        }, function () { busy = false; show(false, 'Sin conexión: no se guardó.'); return false; });
    }
    /** Deja el aviso para la página que sigue y navega. */
    function leaveWith(text, url) {
        if (SAP.dirty) SAP.dirty.set(false);
        try { sessionStorage.setItem('iv2-saved', JSON.stringify({ slug: C.slug, text: text })); } catch (x) {}
        location.href = url;
    }
    try {
        var saved = JSON.parse(sessionStorage.getItem('iv2-saved') || 'null');
        sessionStorage.removeItem('iv2-saved');
        if (saved && saved.slug === C.slug) setTimeout(function () { show(true, saved.text); }, 0);
    } catch (x) {}

    // ---------- botones de la ficha ----------
    function call(btn, url, method, body) {
        if (busy) return;
        busy = true; btn.disabled = true;
        SAP.status('Un momento…', 'info');
        return SAP.fetchJson(url, { method: method, body: body }).then(function (r) {
            busy = false; btn.disabled = false;
            if (!r.ok) { show(false, failText(r)); return null; }
            return r.data;
        }, function () { busy = false; btn.disabled = false; show(false, 'Sin conexión. Intenta de nuevo.'); return null; });
    }
    form.addEventListener('click', function (e) {
        var b = e.target.closest('[data-iv2-test],[data-iv2-clear],[data-iv2-copy],[data-iv2-send]');
        if (!b) return;
        e.preventDefault();
        if (b.hasAttribute('data-iv2-copy')) {
            var url = b.getAttribute('data-iv2-copy');
            var failed = function () { SAP.status('No se pudo copiar: selecciona la URL y usa Ctrl+C', 'warn'); };
            if (!navigator.clipboard) { failed(); return; }
            navigator.clipboard.writeText(url).then(function () { SAP.status('URL copiada', 'ok'); }, failed);
            return;
        }
        if (isDirty()) { SAP.status('Primero guarda o cancela los cambios: esta acción usa lo que ya está guardado', 'warn'); return; }
        if (b.hasAttribute('data-iv2-test')) {
            var p = call(b, C.urls.test, 'POST', C.slug === 'mercadopago' ? { role: b.getAttribute('data-iv2-test') } : {});
            if (p) p.then(function (d) { if (d) show(d.ok, d.message); });
        } else if (b.hasAttribute('data-iv2-send')) {
            var s = call(b, C.urls.send, 'POST', { test_email: $('iv2TestTo').value.trim() });
            if (s) s.then(function (d) { if (d) show(d.ok, d.message); });
        } else {
            SAP.confirm({
                title: 'Quitar ' + b.getAttribute('data-what'),
                message: 'No se pueden recuperar: para volver a usarlas hay que copiarlas otra vez de Mercado Pago. Si están en uso, esa forma de pago puede dejar de funcionar en la tienda.',
                confirmLabel: 'Quitar', cancelLabel: 'Cancelar', danger: true
            }).then(function (ok) {
                if (!ok) return;
                var c = call(b, C.urls.clear, 'DELETE', { role: b.getAttribute('data-iv2-clear'), which: b.getAttribute('data-which') });
                if (c) c.then(function (d) { if (d) leaveWith(d.message, location.href); });
            });
        }
    });
    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.id === 'iv2TestTo') { e.preventDefault(); form.querySelector('[data-iv2-send]').click(); }
    });

    // ---------- barra ----------
    function leave(url) {
        if (!isDirty()) { location.href = url; return; }
        SAP.confirm({ title: '¿Salir sin guardar?', message: 'Se pierden los cambios de ' + C.name + '.', confirmLabel: 'Salir sin guardar', cancelLabel: 'Seguir editando', danger: true })
            .then(function (ok) { if (ok) { SAP.dirty.set(false); location.href = url; } });
    }
    if (C.editing) {
        document.querySelectorAll('[data-sap-action="back"][data-sap-href],[data-sap-action="view"][data-sap-href]').forEach(function (b) { b.removeAttribute('data-sap-href'); });
    }
    document.addEventListener('sap:action', function (e) {
        switch (e.detail && e.detail.id) {
            case 'save': save(); break;
            case 'cancel': case 'view': leave(C.showUrl); break;
            case 'back': leave(C.editing ? C.showUrl : C.listUrl); break;
            case 'refresh': location.reload(); break;
            case 'print': window.print(); break;
        }
    });
    if (C.editing) {
        if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(save);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !e.defaultPrevented && !document.querySelector('.sap-backdrop')) { e.preventDefault(); SAP.actions.trigger('cancel'); }
        });
    }
    if (SAP.statusHint) SAP.statusHint(C.editing ? 'Clave vacía = se conserva la guardada · Guardar (Ctrl+S)' : 'Ficha en modo ver');
})();
