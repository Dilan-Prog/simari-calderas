/*
 * Embudo de Venta · Crear v2 (VentasCRM-sales-funnel.dc.html, pantalla «crear»). Ficha en modo crear: valida con los
 * mensajes del diseño (M.validate + obligatorios), pinta AVANCE / palomitas / errores por pestaña, Deshacer / Rehacer
 * por instantáneas y guarda por POST (admin.funnel-v2.store): {name, company, phone, email, product, stage, value,
 * agent, acct, next, nextDate, msg, template, params[]}. Los <select data-f4-select> se leen como select nativo (la capa
 * F4 compartida mantiene el mismo valor y dispara «change»). Con cuenta QR se pide Mensaje; con cuenta API, plantilla
 * aprobada y sus parámetros (igual que «Nuevo chat» del tablero); sin cuenta solo se crea el lead.
 */
(function () {
    'use strict';
    var C = window.FUNNEL_CREATE;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;

    var $ = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var hhmm = function () { var d = new Date(); return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); };
    var form = $('fvcForm');
    var FIELDS = ['name', 'company', 'phone', 'email', 'product', 'stage', 'value', 'agent', 'acct', 'next', 'nextDate', 'msg', 'template'];
    var TAB_OF = { name: 'lead', company: 'lead', phone: 'lead', email: 'lead', product: 'lead',
        stage: 'negocio', value: 'negocio', agent: 'negocio', acct: 'negocio', next: 'negocio', nextDate: 'negocio',
        msg: 'conversacion', template: 'conversacion', params: 'conversacion' };
    var TAB_ORDER = ['conversacion', 'lead', 'negocio', 'cotizaciones', 'historial'];
    var REQ = { lead: ['name', 'phone'], negocio: ['stage'] };
    var LABEL = { name: 'Nombre', phone: 'WhatsApp', stage: 'Etapa' };
    var LEAVE = { title: '¿Salir sin guardar?', message: 'No se crea la conversación y se pierden los datos de todas las pestañas.' };
    var done = false;

    function fieldBox(k) { return form && form.querySelector('.fvc-f[data-field="' + k + '"]'); }
    function byId(list, id) { return (list || []).filter(function (x) { return String(x.id) === String(id); })[0] || null; }
    function tplOf(name) { return (C.templates || []).filter(function (t) { return t.name === name; })[0] || null; }

    // ---------- estado ----------
    var vals = {};
    FIELDS.forEach(function (k) { vals[k] = C.values[k] == null ? '' : String(C.values[k]); });
    vals.params = [];
    function read() { return JSON.parse(JSON.stringify(vals)); }
    function key(v) {
        var o = {};
        Object.keys(v).sort().forEach(function (k) { o[k] = typeof v[k] === 'string' ? v[k].trim() : v[k]; });
        return JSON.stringify(o);
    }
    function paint() {
        FIELDS.forEach(function (k) {
            var el = $('fld-' + k);
            if (el && el.value !== vals[k]) {
                el.value = vals[k];
                if (el.tagName === 'SELECT') el.dispatchEvent(new CustomEvent('sap:f4-sync', { bubbles: true }));
            }
        });
        renderParams();
        paintDateTimes();
    }
    // ---------- Fecha y hora (calendario SAP + HH:MM) → hidden fld-{k} «aaaa-mm-ddTHH:MM» ----------
    function paintDateTimes() {
        document.querySelectorAll('[data-dt-for]').forEach(function (w) {
            var k = w.getAttribute('data-dt-for'), v = String(vals[k] || ''), d = $('fld-' + k + '-d'), t = $('fld-' + k + '-t');
            if (d && d.value !== v.slice(0, 10)) d.value = v.slice(0, 10);
            if (t && document.activeElement !== t && t.value !== v.slice(11, 16)) t.value = v.slice(11, 16);
        });
    }
    document.querySelectorAll('[data-dt-for]').forEach(function (w) {
        var k = w.getAttribute('data-dt-for'), h = $('fld-' + k), d = $('fld-' + k + '-d'), t = $('fld-' + k + '-t');
        if (!h || !d || !t) return;
        var sync = function () {
            var hm = t.value.trim().replace(/^(\d{1,2})(\d{2})$/, '$1:$2'), m = /^(\d{1,2}):(\d{2})$/.exec(hm);
            // Hora vacía = 10:00; hora mal escrita se manda tal cual para que el servidor la marque.
            var time = !hm ? '10:00' : (m && +m[1] < 24 && +m[2] < 60 ? String(m[1]).padStart(2, '0') + ':' + m[2] : hm);
            var nv = d.value ? d.value + 'T' + time : '';
            if (h.value !== nv) { h.value = nv; h.dispatchEvent(new Event('input', { bubbles: true })); }
        };
        d.addEventListener('change', sync);
        t.addEventListener('input', sync);
        t.addEventListener('change', sync);
    });
    function write(v) { vals = JSON.parse(JSON.stringify(v)); paint(); afterChange(true); }

    FIELDS.forEach(function (k) {
        var el = $('fld-' + k);
        if (!el) return;
        var on = function () { if (done) return; vals[k] = el.value; if (k === 'template') { vals.params = []; renderParams(); } afterChange(); };
        el.addEventListener('input', on);
        el.addEventListener('change', on);
    });

    // ---------- cuenta: QR (Mensaje) / API (Plantilla + parámetros) / sin chat ----------
    function account() { return byId(C.accounts, vals.acct); }
    function kind() { var a = account(); return !a ? 'none' : (a.isQr ? 'qr' : 'api'); }
    function renderParams() {
        var box = $('fvcParams'), wrap = fieldBox('params');
        if (!box || !wrap) return;
        var tpl = kind() === 'api' ? tplOf(vals.template) : null;
        var ps = tpl ? tpl.params : [];
        wrap.hidden = !tpl;
        if (box.__tpl !== (tpl ? tpl.name : '') || box.children.length !== ps.length) {
            box.__tpl = tpl ? tpl.name : '';
            box.innerHTML = ps.map(function (p, i) {
                var v = vals.params[i] != null ? vals.params[i] : (i === 0 ? String(vals.name || '').replace(/^(Ing\.|Lic\.|Dr\.|Arq\.)\s+/, '').split(' ')[0] : '');
                vals.params[i] = v;
                return '<input class="fld fvc-in" data-param="' + i + '" aria-label="Parámetro ' + esc(p) + '" placeholder="' + esc(p) + '" value="' + esc(v) + '">';
            }).join('');
        } else {
            Array.prototype.forEach.call(box.querySelectorAll('[data-param]'), function (inp) {
                var i = +inp.getAttribute('data-param');
                if (inp.value !== (vals.params[i] || '')) inp.value = vals.params[i] || '';
            });
        }
        var out = $('fvcTplPreview');
        if (out) {
            if (!tpl) out.textContent = '—';
            else if (tpl.body) {
                var txt = tpl.body;
                tpl.params.forEach(function (p, i) { var v = vals.params[i] || '[' + p + ']'; txt = txt.split('{{' + (i + 1) + '}}').join(v).split('%' + (i + 1)).join(v); });
                out.textContent = txt;
            } else {
                out.textContent = 'Plantilla «' + tpl.label + '»' + (tpl.params.length ? ' · ' + tpl.params.map(function (p, i) { return p + ': ' + (vals.params[i] || '[' + p + ']'); }).join(' · ') : '');
            }
        }
    }
    var paramsBox = $('fvcParams');
    if (paramsBox) paramsBox.addEventListener('input', function (e) {
        var i = e.target.getAttribute('data-param');
        if (i == null || done) return;
        vals.params[+i] = e.target.value;
        renderParams();
        afterChange();
    });
    function paintKind() {
        var k = kind();
        var tplBox = fieldBox('template'); if (tplBox) tplBox.hidden = k !== 'api';
        var msgBox = fieldBox('msg');
        if (msgBox) {
            msgBox.hidden = k === 'api';
            var ta = $('fld-msg');
            if (ta) { ta.disabled = k === 'none'; ta.placeholder = k === 'none' ? 'Sin chat: no se envía mensaje' : 'Hola, soy … de Equiterm'; }
            var lt = msgBox.querySelector('.fvc-f__lt');
            if (lt) lt.innerHTML = 'Mensaje' + (k === 'qr' ? '<span class="fvc-f__req"> *</span>' : '');
            var opt = msgBox.querySelector('.fvc-f__opt'); if (opt) opt.hidden = k === 'qr';
        }
        var tlt = tplBox && tplBox.querySelector('.fvc-f__lt');
        if (tlt) tlt.innerHTML = 'Plantilla<span class="fvc-f__req"> *</span>';
        var topt = tplBox && tplBox.querySelector('.fvc-f__opt'); if (topt) topt.hidden = true;
        var note = $('fvcMsgNote');
        if (note) note.textContent = k === 'qr' ? 'WhatsApp QR no usa plantillas: el chat se abre con este mensaje.'
            : (k === 'none' ? 'Sin cuenta de WhatsApp se crea solo el lead en la etapa elegida.' : 'Con la ventana de 24 h cerrada solo se pueden enviar plantillas aprobadas.');
        var win = k === 'api' ? 'Cerrada · usar plantilla' : (k === 'qr' ? 'No aplica (QR)' : '—');
        var meta = $('fvcWinMeta'); if (meta) meta.textContent = k === 'none' ? 'Sin chat' : 'Ventana 24 h: ' + win;
        renderParams();
        return win;
    }

    // ---------- encabezado y avance ----------
    function paintHeader() {
        var set = function (id, t) { var el = $(id); if (el) el.textContent = t; };
        var a = account();
        var st = byId(C.stages, vals.stage);
        var ag = byId(C.agents, vals.agent);
        set('fvcHeadTitle', vals.name.trim() || 'Nueva conversación');
        set('fvcHeadEyebrow', 'EMBUDO DE VENTA · ' + (a ? 'WHATSAPP ' + String(a.name).toUpperCase() : 'SIN CHAT'));
        set('fvcHeadPhone', vals.phone.trim() || '—');
        set('fvcHeadStage', st ? st.name + ' · ' + st.prob + ' %' : '—');
        set('fvcHeadAgent', ag ? ag.name : 'Sin asignar');
        set('fvcHeadWin', paintKind());
        var v = Number(String(vals.value || '').replace(/[,$\s]/g, '')) || 0;
        set('fvcHeadValue', v ? '$' + v.toLocaleString('es-MX') : '—');
        set('fvcHeadWeighted', '$' + Math.round(v * (st ? Number(st.prob) || 0 : 0) / 100).toLocaleString('es-MX'));
    }
    function missing(tab) { return (REQ[tab] || []).filter(function (k) { return !String(vals[k] || '').trim(); }); }
    function paintProgress() {
        var n = 0;
        Object.keys(REQ).forEach(function (tab) {
            var miss = missing(tab);
            var errN = errors.filter(function (e) { return e.tab === tab; }).length;
            var ok = !miss.length && !errN;
            if (ok) n++;
            var seg = document.querySelector('#fvcProg [data-seg="' + tab + '"]');
            if (seg) { seg.classList.toggle('is-done', ok); seg.title = C.tabNames[tab] + (ok ? ': completa' : ': faltan obligatorios'); }
            var d = document.querySelector('[data-sap-tab="' + tab + '"] [data-tab-done]');
            var dot = document.querySelector('[data-sap-tab="' + tab + '"] [data-tab-dot]');
            if (d) d.hidden = !ok;
            if (dot) {
                dot.hidden = !miss.length || errN > 0;
                var tip = 'Faltan: ' + miss.map(function (k) { return LABEL[k] || k; }).join(', ');
                dot.title = tip; dot.setAttribute('aria-label', tip);
            }
        });
        var total = Object.keys(REQ).length;
        var t = $('fvcProgText'); if (t) t.textContent = n + ' de ' + total;
        var r = $('fvcProgRight'); if (r) { r.textContent = n === total ? 'Listo para guardar' : 'Faltan ' + (total - n); r.classList.toggle('is-done', n === total); }
    }

    // ---------- validación (mensajes del diseño) ----------
    var errors = [];
    var errIdx = 0;
    function validate() {
        var e = [];
        var name = vals.name.trim(), phone = vals.phone.trim(), email = vals.email.trim(), value = vals.value.trim();
        if (!name) e.push({ k: 'name', msg: 'El nombre del contacto es obligatorio.' });
        if (phone.replace(/\D/g, '').length < 10) e.push({ k: 'phone', msg: 'El número de WhatsApp debe tener al menos 10 dígitos.' });
        if (email && !/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(email)) e.push({ k: 'email', msg: 'El correo del lead no es válido.' });
        if (!vals.stage) e.push({ k: 'stage', msg: 'Etapa es obligatorio.' });
        if (value !== '' && !(Number(value.replace(/[,$\s]/g, '')) >= 0)) e.push({ k: 'value', msg: 'El valor debe ser un número en MXN.' });
        if (vals.next.trim() && !vals.nextDate.trim()) e.push({ k: 'nextDate', msg: 'La próxima actividad necesita fecha y hora.' });
        else if (vals.nextDate.trim() && !/^\d{4}-\d{2}-\d{2}T([01]\d|2[0-3]):[0-5]\d$/.test(vals.nextDate.trim())) e.push({ k: 'nextDate', msg: 'La fecha y hora no es válida: DD/MM/AAAA y HH:MM en 24 h.' });
        var k = kind();
        if (k === 'qr' && !vals.msg.trim()) e.push({ k: 'msg', msg: 'Escribe el primer mensaje: WhatsApp QR no usa plantillas.' });
        if (k === 'api') {
            var tpl = tplOf(vals.template);
            if (!vals.template) e.push({ k: 'template', msg: 'Elige una plantilla aprobada para abrir la conversación.' });
            else if (tpl) {
                var miss = tpl.params.filter(function (p, i) { return !String(vals.params[i] || '').trim(); });
                if (miss.length) e.push({ k: 'params', msg: 'Completa los parámetros de la plantilla: ' + miss.join(', ') + '.' });
            }
        }
        e.forEach(function (x) { x.tab = TAB_OF[x.k] || 'lead'; });
        e.sort(function (a, b) { return TAB_ORDER.indexOf(a.tab) - TAB_ORDER.indexOf(b.tab); });
        return e;
    }
    function paintErrors() {
        if (!form) return;
        form.querySelectorAll('.fvc-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        form.querySelectorAll('.fvc-f__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
        errors.forEach(function (er) {
            var f = fieldBox(er.k);
            if (f) f.classList.add('has-err');
            var m = $('msg-' + er.k);
            if (m) { m.textContent = er.msg; m.hidden = false; }
            var el = $('fld-' + er.k); if (el && el.type === 'hidden') el = $('fld-' + er.k + '-d__dp') || $('fld-' + er.k + '-d'); if (el) el.setAttribute('aria-invalid', 'true');
        });
        TAB_ORDER.forEach(function (slug) {
            var b = document.querySelector('[data-sap-tab="' + slug + '"] [data-tab-err]');
            if (!b) return;
            var n = errors.filter(function (x) { return x.tab === slug; }).length;
            b.hidden = !n; b.textContent = n || '';
            b.setAttribute('aria-label', n + (n === 1 ? ' error' : ' errores'));
        });
        var box = $('fvcErr');
        if (!box) return;
        if (!errors.length) { box.hidden = true; return; }
        var tabs = [];
        errors.forEach(function (x) { var n = C.tabNames[x.tab]; if (tabs.indexOf(n) === -1) tabs.push(n); });
        $('fvcErrText').textContent = errors.length === 1
            ? 'No se guardó: 1 error en la pestaña ' + C.tabNames[errors[0].tab] + ' — ' + errors[0].msg
            : 'No se guardó: ' + errors.length + ' errores en ' + (tabs.length < 2 ? tabs.join('') : tabs.slice(0, -1).join(', ') + ' y ' + tabs[tabs.length - 1]) + '. Guardar revisa todas las pestañas.';
        $('fvcErrNext').hidden = errors.length < 2;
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
    var goBtn = $('fvcErrGo'); if (goBtn) goBtn.addEventListener('click', function () { goError(errIdx); });
    var nextBtn = $('fvcErrNext'); if (nextBtn) nextBtn.addEventListener('click', function () { goError(errIdx + 1); });

    // ---------- cambios, deshacer / rehacer ----------
    var baseKey = key(read());
    var past = [], future = [], lastSnap = JSON.stringify(read()), tSnap = null;
    function isDirty() { return !done && key(read()) !== baseKey; }
    function afterChange(fromHistory) {
        if (errors.length) { errors = validate(); paintErrors(); }
        paintHeader();
        paintProgress();
        var d = isDirty();
        if (SAP.dirty) SAP.dirty.set(d);
        if (d && !fromHistory) SAP.status && SAP.status('Cambios sin guardar', 'warn');
        if (!fromHistory) {
            clearTimeout(tSnap);
            tSnap = setTimeout(function () {
                var s = JSON.stringify(read());
                if (s !== lastSnap) { past.push(lastSnap); future = []; lastSnap = s; paintHistory(); }
            }, 350);
        }
    }
    function paintHistory() { if (SAP.actions) { SAP.actions.setEnabled('undo', !done && past.length > 0); SAP.actions.setEnabled('redo', !done && future.length > 0); } }
    function undo() { if (!past.length || done) return; future.push(lastSnap); lastSnap = past.pop(); write(JSON.parse(lastSnap)); paintHistory(); SAP.status('Se deshizo el último cambio', 'info'); }
    function redo() { if (!future.length || done) return; past.push(lastSnap); lastSnap = future.pop(); write(JSON.parse(lastSnap)); paintHistory(); SAP.status('Se rehízo el cambio', 'info'); }

    // ---------- guardar ----------
    function payload() {
        var p = {};
        FIELDS.forEach(function (k) { p[k] = String(vals[k] || '').trim(); });
        var k = kind();
        p.stage = p.stage ? +p.stage : null;
        p.agent = p.agent ? +p.agent : null;
        p.acct = p.acct ? +p.acct : null;
        p.msg = k === 'qr' ? p.msg : '';
        p.template = k === 'api' ? p.template : '';
        var tpl = k === 'api' ? tplOf(p.template) : null;
        p.params = tpl ? tpl.params.map(function (x, i) { return String(vals.params[i] || '').trim(); }) : [];
        return p;
    }
    var saving = false;
    function save(opts) {
        opts = opts || {};
        if (saving || done) return Promise.resolve(false);
        errors = validate();
        paintErrors(); paintProgress();
        if (errors.length) {
            $('fvcOk').hidden = true;
            SAP.status('No se guardó', 'bad');
            goError(0);
            return Promise.resolve(false);
        }
        saving = true;
        SAP.status('Guardando…', 'info');
        return SAP.fetchJson(C.storeUrl, { method: 'POST', body: payload() }).then(function (r) {
            saving = false;
            if (r.status === 422 && r.data) {
                errors = [];
                var other = [];
                Object.keys(r.data.errors || {}).forEach(function (k) {
                    var m = r.data.errors[k][0], kk = k.indexOf('params') === 0 ? 'params' : k;
                    if (TAB_OF[kk]) errors.push({ k: kk, tab: TAB_OF[kk], msg: m }); else other.push(m);
                });
                if (!errors.length && !other.length && r.data.message) other.push(r.data.message);
                paintErrors(); paintProgress();
                if (errors.length) goError(0);
                SAP.status(other.length ? 'No se guardó: ' + other[0] : 'No se guardó', 'bad');
                return false;
            }
            if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo crear la conversación.', 'bad'); return false; }
            var d = r.data;
            if (SAP.dirty) SAP.dirty.set(false);
            var text = d.message + ' · ' + hhmm() + (d.warnings && d.warnings.length ? ' · ' + d.warnings.join(' ') : '');
            if (opts.another) {
                try { sessionStorage.setItem('fvc-saved-new', JSON.stringify({ text: '«' + d.name + '» se creó. Este es un formulario nuevo para la siguiente.', status: text })); } catch (x) {}
                location.href = C.createUrl;
                return true;
            }
            done = true;
            if (form) form.classList.add('is-done');
            form && form.querySelectorAll('input,select,textarea').forEach(function (el) { el.readOnly = true; if (el.tagName === 'SELECT') el.disabled = true; });
            ['save', 'save-new', 'undo', 'redo'].forEach(function (id) { if (SAP.actions) SAP.actions.setEnabled(id, false); });
            var pill = $('fvcHeadStatus');
            if (pill) {
                var st = byId(C.stages, vals.stage) || {};
                var tone = st.won ? ['#15803d', '#e6f4ea', '#16a34a', 'Ganado'] : (st.lost ? ['#4b5563', '#f0f1f3', '#9ca3af', 'Perdido'] : ['#1d4ed8', '#e8effd', '#2563eb', 'Abierto']);
                pill.style.color = tone[0]; pill.style.background = tone[1];
                pill.querySelector('.fvc-pill__dot').style.background = tone[2];
                pill.querySelector('[data-text]').textContent = tone[3];
            }
            var last = $('fvcHeadLast'); if (last && d.conversation_id) last.textContent = 'ahora';
            showOk(text, d.lead_url, true);
            SAP.status(text, 'ok');
            return true;
        }, function () { saving = false; SAP.status('Sin conexión: no se guardó.', 'bad'); return false; });
    }
    function showOk(text, url, another) {
        var box = $('fvcOk'); if (!box) return;
        $('fvcOkText').textContent = text;
        var ver = $('fvcOkVer');
        ver.hidden = !url; ver.onclick = function () { location.href = url; };
        var otro = $('fvcOkOtro');
        if (otro) { otro.hidden = !another; otro.onclick = function () { location.href = C.createUrl; }; }
        box.hidden = false;
        $('fvcErr').hidden = true;
    }
    try {
        var savedNew = JSON.parse(sessionStorage.getItem('fvc-saved-new') || 'null');
        if (savedNew) {
            sessionStorage.removeItem('fvc-saved-new');
            showOk(savedNew.text, null, false);
            setTimeout(function () { SAP.status(savedNew.status, 'ok'); }, 0);
        }
    } catch (x) {}

    // ---------- salir ----------
    function leave(url) {
        if (!url) return;
        if (!isDirty()) { location.href = url; return; }
        var ask = SAP.confirmLeave ? SAP.confirmLeave(LEAVE) : Promise.resolve(window.confirm(LEAVE.title));
        ask.then(function (ok) { if (ok) { if (SAP.dirty) SAP.dirty.set(false); location.href = url; } });
    }
    document.querySelectorAll('[data-sap-action="back"][data-sap-href]').forEach(function (b) { b.removeAttribute('data-sap-href'); });

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        switch (id) {
            case 'save': save(); break;
            case 'save-new': save({ another: true }); break;
            case 'undo': undo(); break;
            case 'redo': redo(); break;
            case 'cancel': leave(C.boardUrl); break;
            case 'back': leave(C.boardUrl); break;
        }
    });
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(); });
    if (SAP.dirty && SAP.dirty.onLeave) SAP.dirty.onLeave(function () { return isDirty() ? LEAVE : null; });
    document.addEventListener('keydown', function (e) {
        if (document.querySelector('.sap-backdrop, .sap-f4-dialog')) return;
        if (e.key === 'Escape') { e.preventDefault(); if (SAP.actions) SAP.actions.trigger('cancel'); }
    });

    // ---------- arranque ----------
    paint();
    paintHeader();
    paintProgress();
    paintHistory();
    if (SAP.statusHint) SAP.statusHint('Guardar revisa todas las pestañas · Esc cancela');
})();
