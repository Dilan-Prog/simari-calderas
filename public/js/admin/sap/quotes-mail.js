/* Cotizaciones v2 — Enviar por correo: plantilla, variables de este envío, vista previa en vivo, prueba y envío. */
(function () {
    'use strict';
    var SAP = window.SAP, P = window.EmailPicker, el = document.getElementById('qmConfig'), form = document.getElementById('qmForm');
    if (!SAP || !P || !el || !form) return;
    var C = JSON.parse(el.textContent), auto = C.auto, own = {}, ticket = 0, timer = null, busy = false;
    var KEYS = ['name', 'company', 'valid_until', 'seller', 'message'];
    function f(n) { return form.querySelector('[name="' + n + '"]'); }
    function fld(n) { return form.querySelector('.pyf-fld[data-fid="' + n + '"]'); }
    function status(m, t) { SAP.status(m, t || 'info', { timeout: 9000 }); }
    function body() {
        var ch = {};
        KEYS.forEach(function (k) { if (own[k] && (k !== 'message' || C.hasText[f('template_id').value])) ch[k] = f(k).value; });
        return { template_id: f('template_id').value, changes: ch, to: f('to').value.trim(), cc: f('cc').value.trim() };
    }
    function paint() {
        KEYS.forEach(function (k) { P.tag(fld(k), own[k] ? true : 'Automático', function () { own[k] = false; f(k).value = auto[k] || ''; paint(); draw(0); }); });
        var has = !!C.hasText[f('template_id').value];
        fld('message').hidden = !has;
        form.querySelector('[data-qm-notext]').hidden = has;
        form.querySelector('[data-qm-to]').textContent = f('to').value || '—';
    }
    function draw(wait) {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var mine = ++ticket;
            SAP.fetchJson(C.preview, { method: 'POST', body: body() }).then(function (r) {
                if (mine !== ticket) return;
                var d = r.data || {};
                if (!r.ok) { errors(d); return; }
                form.querySelector('[data-qm-subject]').textContent = d.subject;
                form.querySelector('[data-qm-view]').srcdoc = d.html;
                if (!own.message) { auto.message = d.message || ''; f('message').value = auto.message; }
            }, function () { status('No se pudo armar la vista previa: revisa tu conexión.', 'bad'); });
        }, wait);
    }
    function errors(d) {
        var es = (d && d.errors) || {}, first = null;
        Array.prototype.forEach.call(form.querySelectorAll('.pyf-fld'), function (x) {
            var id = x.getAttribute('data-fid'), e = es[id] || es['changes.' + id], m = x.querySelector('.pyf-fld__msg');
            x.classList.toggle('is-err', !!e); m.hidden = !e; m.textContent = e ? e[0] : '';
            if (e && !first) first = x;
        });
        if (first) { var i = first.querySelector('input,textarea,select'); if (i) i.focus(); }
        if (d) status(Object.keys(es).length ? es[Object.keys(es)[0]][0] : (d.message || 'No se pudo completar.'), 'bad');
    }
    function post(url, wait, done) {
        if (busy) return;
        busy = true; errors(null); status(wait, 'info');
        SAP.fetchJson(url, { method: 'POST', body: body() }).then(function (r) { busy = false; if (r.ok) done(r.data); else errors(r.data || {}); },
            function () { busy = false; status('No se pudo enviar: revisa tu conexión.', 'bad'); });
    }

    form.addEventListener('input', function (e) {
        var n = e.target.name;
        if (KEYS.indexOf(n) >= 0) { own[n] = e.target.value !== (auto[n] || ''); paint(); draw(400); }
        if (n === 'to') paint();
    });
    f('template_id').addEventListener('change', function () { paint(); draw(0); });
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        if (id === 'mail-test') { e.preventDefault(); post(C.test, 'Enviando la prueba…', function (d) { status(d.message, 'ok'); }); }
        if (id !== 'mail-send') return;
        e.preventDefault();
        var to = f('to').value.trim();
        if (!to) { errors({ errors: { to: ['Escribe a qué correo se manda.'] } }); return; }
        SAP.confirm({
            title: C.resend ? '¿Reenviar la cotización?' : '¿Enviar la cotización al cliente?',
            message: 'Se enviará ' + C.folio + ' con el PDF a ' + to + (f('cc').value.trim() ? ', con copia a ' + f('cc').value.trim() : '') + '. Queda como Enviada y empieza el seguimiento automático.',
            confirmLabel: C.resend ? 'Reenviar' : 'Enviar'
        }).then(function (ok) {
            if (ok) post(C.send, 'Enviando ' + C.folio + '…', function (d) {
                try { sessionStorage.setItem('qv2-flash', JSON.stringify({ msg: d.message, tone: 'ok' })); } catch (x) {}
                window.location.href = d.redirect;
            });
        });
    });
    P.link(form); paint(); draw(0);
})();
