/**
 * Embudo de Venta · Configuración v2 (Embudo-configuracion.dc.html).
 *
 *  - Formulario con cambios sin guardar: chip del encabezado, punto naranja en la pestaña, Guardar / Cancelar cambios
 *    habilitados solo con cambios, SAP.dirty para el aviso «¿Desea guardar los cambios?» al salir.
 *  - Guardar → PUT admin.funnel-v2.settings.update (JSON). Con error: borde rojo, mensaje bajo el campo, contador en
 *    la pestaña y el aviso «No se guardó… Ir al error →». Con éxito recarga (el aviso verde viene de la sesión).
 *  - Probar correo → POST admin.funnel-v2.settings.test-mail con el remitente GUARDADO.
 *  - Pestañas: «Todas las secciones» (dos columnas) o una sola sección.
 * Contrato: side-session-notes/contratos-audiencias-config-embudo-sap.md (CFG).
 */
(function () {
    'use strict';
    var root = document.querySelector('[data-funnel-settings]');
    if (!root || !window.SAP) return;
    var cfgEl = root.querySelector('[data-fcfg-config]');
    var C = {};
    try { C = JSON.parse(cfgEl ? cfgEl.textContent : '{}') || {}; } catch (e) { C = {}; }
    var U = C.urls || {};
    var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
    var FIELD_SEC = { from: 'mail', name: 'mail', user: 'mail', pass: 'mail', clear: 'mail', wa: 'wa', slaH: 'aten', slaRed: 'aten', rules: 'aten' };
    var SERVER_KEY = {
        whatsapp_account_id: 'wa', mail_from_address: 'from', mail_from_name: 'name', mail_username: 'user', mail_password: 'pass',
        clear_mailbox: 'clear', sla_unanswered_hours: 'slaH', sla_red_hours: 'slaRed', sla_rules: 'rules'
    };
    var FIELD_ID = { from: 'fld-from', name: 'fld-name', user: 'fld-user', pass: 'fld-pass', slaH: 'fld-slah', slaRed: 'fld-slar' };

    function $(sel, ctx) { return (ctx || root).querySelector(sel); }
    function $$(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
    function clone(x) { return JSON.parse(JSON.stringify(x)); }
    // Comparación con llaves ordenadas: las reglas llegan del servidor en orden alfabético y read() las toma en el
    // orden de la pantalla; sin ordenar, la página nacía con «Cambios sin guardar».
    function stable(x) {
        if (Array.isArray(x)) return x.map(stable);
        if (x && typeof x === 'object') { var o = {}; Object.keys(x).sort().forEach(function (k) { o[k] = stable(x[k]); }); return o; }
        return x;
    }
    function same(a, b) { return JSON.stringify(stable(a)) === JSON.stringify(stable(b)); }
    function trim(s) { return String(s == null ? '' : s).trim(); }

    // ---------- estado ----------
    var st0 = C.state || {};
    var saved = {
        wa: Number(st0.wa || 0), from: st0.from || '', name: st0.name || '', user: st0.user || '', pass: '', clear: false,
        slaH: String(st0.slaH || '48'), slaRed: String(st0.slaRed || '48'), rules: Object.assign({}, st0.rules || {})
    };
    var tab = 'todo';
    var errors = {};

    function read() {
        var f = { rules: {} };
        var r = $('input[data-f="wa"]:checked');
        f.wa = r ? Number(r.value) : 0;
        ['from', 'name', 'user', 'pass', 'slaH', 'slaRed'].forEach(function (k) { var el = $('[data-f="' + k + '"]'); f[k] = el ? el.value : ''; });
        var cl = $('[data-f="clear"]');
        f.clear = !!(cl && cl.checked);
        $$('[data-rule]').forEach(function (c) { f.rules[c.getAttribute('data-rule')] = c.checked; });
        return f;
    }
    function write(f) {
        $$('input[data-f="wa"]').forEach(function (r) { r.checked = Number(r.value) === Number(f.wa); });
        ['from', 'name', 'user', 'pass', 'slaH', 'slaRed'].forEach(function (k) { var el = $('[data-f="' + k + '"]'); if (el) el.value = f[k] == null ? '' : f[k]; });
        var cl = $('[data-f="clear"]');
        if (cl) cl.checked = !!f.clear;
        $$('[data-rule]').forEach(function (c) { c.checked = !!f.rules[c.getAttribute('data-rule')]; });
    }
    function cmp(f) { var c = clone(f); delete c.pass; return c; }
    function isDirty(f) { f = f || read(); return !same(cmp(f), cmp(saved)) || !!trim(f.pass); }
    function secDirty(f, s) {
        return Object.keys(FIELD_SEC).some(function (k) {
            if (FIELD_SEC[k] !== s) return false;
            return k === 'pass' ? !!trim(f.pass) : !same(f[k], saved[k]);
        });
    }

    // Validación (la misma del diseño y del servidor).
    function validate(f) {
        var E = {};
        var from = trim(f.from);
        if (!f.clear && from) {
            if (!EMAIL_RE.test(from) || from.length > 255) E.from = 'Escribe un correo válido' + (C.suggestion ? ', por ejemplo ' + C.suggestion : '') + '.';
            if (!C.hasPass && !trim(f.pass)) E.pass = 'Captura la contraseña del buzón (la que se usa para entrar a ese correo).';
        }
        if (String(f.name || '').length > 255) E.name = 'Máximo 255 caracteres.';
        if (String(f.user || '').length > 190) E.user = 'Máximo 190 caracteres.';
        var h = Number(f.slaH), r = Number(f.slaRed);
        if (!/^\d+$/.test(trim(f.slaH)) || h < 1 || h > 168) E.slaH = 'Usa un número entero de horas entre 1 y 168.';
        if (!/^\d+$/.test(trim(f.slaRed)) || r < 1 || r > 168) E.slaRed = 'Usa un número entero de horas entre 1 y 168.';
        else if (!E.slaH && r < h) E.slaRed = 'Debe ser igual o mayor que «Sin responder» (' + h + ' h).';
        if (!Object.keys(f.rules).some(function (k) { return f.rules[k]; })) E.rules = 'Elige al menos una regla; si no, el indicador siempre marcará 0.';
        return E;
    }

    // ---------- pintado ----------
    function paintErrors() {
        ['from', 'name', 'user', 'pass', 'slaH', 'slaRed'].forEach(function (k) {
            var el = $('[data-f="' + k + '"]'), msg = $('[data-msg="' + k + '"]'), lbl = $('[data-lbl="' + k + '"]');
            var err = errors[k];
            if (el) { el.classList.toggle('is-err', !!err); el.setAttribute('aria-invalid', err ? 'true' : 'false'); }
            if (lbl) lbl.classList.toggle('is-err', !!err);
            if (msg) { msg.classList.toggle('is-err', !!err); msg.textContent = err || msg.getAttribute('data-help') || ''; msg.title = err || ''; }
        });
        ['rules', 'wa'].forEach(function (k) {
            var m = $('[data-msg="' + k + '"]');
            if (m) { m.hidden = !errors[k]; m.textContent = errors[k] || ''; }
        });
        var n = Object.keys(errors).length;
        var b = $('[data-err-banner]');
        if (b) {
            b.hidden = !n;
            $('[data-err-banner-t]').textContent = n ? 'No se guardó: ' + (n === 1 ? 'corrige 1 campo marcado en rojo' : 'corrige ' + n + ' campos marcados en rojo') + '.' : '';
        }
    }
    var CHIP = {
        ok: ['Guardado', '#15803d', '#e6f4ea', '#16a34a'],
        dirty: ['Cambios sin guardar', '#c2410c', '#fff4ec', '#f97316'],
        err: ['Con errores', '#b91c1c', '#fde8e8', '#dc2626']
    };
    function paint() {
        var f = read();
        var dirty = isDirty(f);
        var nErr = Object.keys(errors).length;
        var c = CHIP[nErr ? 'err' : (dirty ? 'dirty' : 'ok')];
        var chip = $('[data-chip]');
        if (chip) {
            chip.style.color = c[1]; chip.style.background = c[2];
            chip.querySelector('.fcfg-chip__dot').style.background = c[3];
            chip.querySelector('[data-chip-t]').textContent = c[0];
        }
        $$('[data-tab]').forEach(function (t) {
            var k = t.getAttribute('data-tab');
            var en = k === 'todo' ? nErr : Object.keys(errors).filter(function (e) { return FIELD_SEC[e] === k; }).length;
            var dot = t.querySelector('[data-tab-dot]'), er = t.querySelector('[data-tab-err]');
            if (dot) dot.hidden = k === 'todo' || !!en || !secDirty(f, k);
            if (er) { er.hidden = !en; er.textContent = String(en); }
        });
        $$('[data-wa-row]').forEach(function (row) { row.classList.toggle('is-on', Number(row.getAttribute('data-wa-row')) === Number(f.wa)); });
        paintWaWarn(f.wa);
        SAP.actions.setEnabled('save', dirty);
        SAP.actions.setEnabled('discard', dirty);
        $$('[data-sap-action="save"]').forEach(function (b) { b.setAttribute('data-sap-tip', dirty ? 'Guardar la configuración del embudo' : 'No hay cambios por guardar'); });
        $$('[data-sap-action="discard"]').forEach(function (b) { b.setAttribute('data-sap-tip', dirty ? 'Descarta lo que no has guardado' : 'No hay cambios'); });
        if (SAP.dirty && SAP.dirty.get() !== dirty) SAP.dirty.set(dirty);
        if (SAP.statusMeta) SAP.statusMeta(dirty ? 'cambios sin guardar' : (C.savedAt ? 'guardado ' + C.savedAt : ''));
    }
    function paintWaWarn(id) {
        var box = $('[data-wa-warn]');
        if (!box) return;
        var a = (C.accounts || []).filter(function (x) { return Number(x.id) === Number(id); })[0];
        var t = '';
        if (a && !a.send) {
            t = a.type === 'qr'
                ? 'La cuenta QR «' + a.name + '» está desconectada: no se podrá enviar hasta que vincules el número en Integraciones › WhatsApp QR. Mientras, se escribe por la cuenta de la conversación del lead.'
                : 'La cuenta «' + a.name + '» no tiene credenciales de la API: no puede enviar. Captúralas en Cuentas de WhatsApp o elige otra.';
        }
        box.hidden = !t;
        $('[data-wa-warn-t]').textContent = t;
    }
    function setTab(k) {
        tab = k;
        $$('[data-tab]').forEach(function (t) { t.setAttribute('aria-selected', t.getAttribute('data-tab') === k ? 'true' : 'false'); });
        $$('[data-sec]').forEach(function (s) { s.hidden = !(k === 'todo' || s.getAttribute('data-sec') === k); });
        var g = $('[data-grid]');
        if (g) g.classList.toggle('is-one', k !== 'todo');
    }

    // ---------- acciones ----------
    var saving = false;
    function save(opts) {
        opts = opts || {};
        if (saving) return Promise.resolve(false);
        var f = read();
        var E = validate(f);
        if (Object.keys(E).length) {
            errors = E;
            var first = Object.keys(E)[0];
            if (tab !== 'todo') setTab(FIELD_SEC[first] || tab);
            paintErrors(); paint();
            var n = Object.keys(E).length;
            SAP.status('No se guardó: ' + (n === 1 ? 'corrige 1 campo' : 'corrige ' + n + ' campos') + ' · ' + E[first], 'bad');
            return Promise.resolve(false);
        }
        saving = true;
        SAP.actions.setEnabled('save', false);
        var rules = Object.keys(f.rules).filter(function (k) { return f.rules[k]; });
        var body = {
            whatsapp_account_id: f.wa || null,
            mail_from_address: trim(f.from) || null,
            mail_from_name: trim(f.name) || null,
            mail_username: trim(f.user) || null,
            mail_password: trim(f.pass) ? f.pass : null,
            clear_mailbox: f.clear ? 1 : 0,
            sla_unanswered_hours: Number(f.slaH),
            sla_red_hours: Number(f.slaRed),
            sla_rules: rules
        };
        return SAP.fetchJson(U.update, { method: 'PUT', body: body }).then(function (r) {
            saving = false;
            if (r.ok && r.data && r.data.success) {
                errors = {};
                SAP.dirty.set(false);
                SAP.status(r.data.message || 'Configuración del embudo guardada.', 'ok');
                if (!opts.leaving) window.location.href = window.location.pathname;
                return true;
            }
            var se = (r.data && r.data.errors) || {};
            errors = {};
            Object.keys(se).forEach(function (k) {
                var key = SERVER_KEY[k] || SERVER_KEY[k.split('.')[0]];
                if (key && !errors[key]) errors[key] = [].concat(se[k])[0];
            });
            paintErrors(); paint();
            var msg = Object.keys(errors).length ? errors[Object.keys(errors)[0]] : ((r.data && r.data.message) || 'No se pudo guardar la configuración.');
            SAP.status('No se guardó: ' + msg, 'bad');
            return false;
        }, function () {
            saving = false; paint();
            SAP.status('No se pudo guardar: revisa tu conexión e intenta de nuevo', 'bad');
            return false;
        });
    }
    function discard() {
        var f = clone(saved);
        write(f);
        errors = {};
        var t = $('[data-test-to]');
        if (t) { t.classList.remove('is-err'); }
        paintErrors(); paint();
        SAP.status('Cambios descartados: se volvió a lo guardado', 'info');
    }
    function goErr() {
        var k = Object.keys(errors)[0];
        if (!k) return;
        if (tab !== 'todo') setTab(FIELD_SEC[k] || tab);
        var el = FIELD_ID[k] ? document.getElementById(FIELD_ID[k]) : null;
        if (!el && k === 'rules') el = $('[data-rule]');
        if (!el && k === 'wa') el = $('input[data-f="wa"]');
        if (el && el.focus) setTimeout(function () { el.focus(); }, 30);
        SAP.status(errors[k], 'bad');
    }

    function testErr(msg) {
        var el = $('[data-test-to]'), m = $('[data-msg="test"]');
        if (el) { el.classList.toggle('is-err', !!msg); el.setAttribute('aria-invalid', msg ? 'true' : 'false'); }
        if (m) { m.classList.toggle('is-err', !!msg); m.textContent = msg || m.getAttribute('data-help') || ''; }
    }
    var testing = false;
    function sendTest() {
        if (testing) return;
        if (tab !== 'todo' && tab !== 'mail') setTab('mail');
        var input = $('[data-test-to]');
        var to = trim(input && input.value);
        if (!to) { testErr('Escribe a qué correo mandar la prueba.'); SAP.status('Prueba no enviada: falta el correo de destino', 'bad'); if (input) input.focus(); return; }
        if (!EMAIL_RE.test(to)) { testErr('Ese correo no es válido.'); SAP.status('Prueba no enviada: el correo de destino no es válido', 'bad'); if (input) input.focus(); return; }
        testErr('');
        testing = true;
        var btn = $('[data-send-test]');
        if (btn) btn.disabled = true;
        var note = isDirty() ? ' (con el remitente guardado; tus cambios aún no se guardan)' : '';
        SAP.status('Enviando la prueba a ' + to + '…', 'info');
        SAP.fetchJson(U.testMail, { method: 'POST', body: { test_to: to } }).then(function (r) {
            testing = false;
            if (btn) btn.disabled = false;
            var d = r.data || {};
            var last = $('[data-last-test]');
            if (d.last && last) { last.hidden = false; last.textContent = d.last.t; last.style.color = d.last.ok ? '#15803d' : '#b91c1c'; }
            if (r.ok && d.success) { SAP.status((d.message || 'Prueba enviada.') + note, 'ok'); return; }
            var e = d.errors && d.errors.test_to ? [].concat(d.errors.test_to)[0] : null;
            if (e) testErr(e);
            SAP.status('Prueba no enviada: ' + (e || d.message || 'error desconocido'), 'bad');
        }, function () {
            testing = false;
            if (btn) btn.disabled = false;
            SAP.status('Prueba no enviada: revisa tu conexión', 'bad');
        });
    }

    // ---------- eventos ----------
    root.addEventListener('input', function (e) {
        var t = e.target;
        if (t.matches('[data-test-to]')) { testErr(''); return; }
        if (!t.matches('[data-f], [data-rule]')) return;
        var k = t.getAttribute('data-f') || (t.hasAttribute('data-rule') ? 'rules' : null);
        // Al corregir un campo con error se vuelve a validar en vivo (como el diseño con showErr).
        if (k && Object.keys(errors).length) {
            var E = validate(read());
            Object.keys(errors).forEach(function (x) { if (!E[x]) delete errors[x]; else errors[x] = E[x]; });
            paintErrors();
        }
        paint();
    });
    root.addEventListener('change', function (e) { if (e.target.matches('[data-f], [data-rule]')) paint(); });
    root.addEventListener('click', function (e) {
        var tb = e.target.closest('[data-tab]');
        if (tb) { setTab(tb.getAttribute('data-tab')); return; }
        var sg = e.target.closest('[data-suggest]');
        if (sg) {
            var v = sg.getAttribute('data-suggest');
            var from = $('[data-f="from"]'), user = $('[data-f="user"]');
            if (from) from.value = v;
            if (user && !trim(user.value)) user.value = v;
            paint();
            if (from) from.focus();
            return;
        }
        if (e.target.closest('[data-send-test]')) { sendTest(); return; }
        if (e.target.closest('[data-go-err]')) { goErr(); }
    });
    var testInput = $('[data-test-to]');
    if (testInput) testInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); sendTest(); } });

    document.addEventListener('sap:action', function (e) {
        switch (e.detail.id) {
            case 'save': save(); break;
            case 'discard': discard(); break;
            case 'test-mail': sendTest(); break;
            case 'print': window.print(); break;
            case 'refresh': window.location.reload(); break;
        }
    });
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save({ leaving: true }); });

    // Íconos del diseño que no están en x-sap.icon.
    var ICONS = { 'test-mail': (C.icons || {}).send, 'open-board': (C.icons || {}).board, 'wa-accounts': (C.icons || {}).chat, 'mail-accounts': (C.icons || {}).mail, discard: (C.icons || {}).undo };
    Object.keys(ICONS).forEach(function (id) {
        if (!ICONS[id]) return;
        document.querySelectorAll('[data-sap-action="' + id + '"] svg.sap-btn__icon path').forEach(function (p) { p.setAttribute('d', ICONS[id]); });
    });

    if (SAP.statusHint) SAP.statusHint('Configuración del embudo · edita y guarda con «Guardar»');
    if (root.querySelector('[data-ok-banner]')) SAP.status(root.querySelector('[data-ok-banner] .fcfg-banner__t').textContent, 'ok');
    else SAP.status('', 'info');
    setTab('todo');
    paint();
})();
