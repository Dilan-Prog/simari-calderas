/*
 * Audiencias v2 — Ficha Ver / Crear / Editar (Comunicacion-audiences.dc.html; mismo motor que leads-replies-ficha.js).
 * Datos generales (Nombre, Descripción, Tipo), Origen y canales (Inbox de entrada, Inbox de correo, Clientes), Reglas
 * (dinámicas: etapa, canal, etiqueta, responsable, última actividad, cliente ligado, cumplir + vista previa real),
 * Miembros (AUD-EXT: tabla con canal, bandeja, correo, WhatsApp, etapa, último mensaje y agregado; en personalizadas
 * «Agregar desde Inbox…» (F4) y Quitar, que se aplican al Guardar) y Destino (lista de correo).
 * Validaciones con los textos del diseño (M.validate); Guardar manda JSON; Deshacer / Rehacer por instantáneas;
 * Duplicar (Crear ?copiar=), Sincronizar, Usar en campaña, Exportar (CSV clásicos) y Eliminar (AudiencesDelete).
 */
(function () {
    'use strict';
    var C = window.AUDIENCES_FICHA;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;

    var $ = function (id) { return document.getElementById(id); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var hhmm = function () { var d = new Date(); return d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0'); };
    var intf = new Intl.NumberFormat('en-US');
    var MODE = C.mode;
    var EDITING = MODE !== 'ver';
    var form = $('aufForm');
    var TEXTS = ['name', 'desc'];
    var MULTIS = ['rStage', 'rCanal', 'rTag']; // varios valores, separados por coma
    var SELECTS = ['tipo', 'rResp', 'rAct', 'rCli', 'match', 'list'];
    var SWITCHES = ['chEnt', 'chCor', 'chCli', 'sync'];
    var RULE_KEYS = ['chEnt', 'chCor', 'chCli', 'rStage', 'rCanal', 'rTag', 'rResp', 'rAct', 'rCli', 'match'];
    var CH = { chEnt: 'Inbox de entrada', chCor: 'Inbox de correo', chCli: 'Clientes' };
    var I = {
        plus: 'M12 5v14M5 12h14', minus: 'M5 12h14', search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3'
    };
    function svg(d, w) { return '<svg width="' + (w || 14) + '" height="' + (w || 14) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>'; }
    function S(v) { return v === undefined || v === null || v === true || v === false ? '' : String(v); }
    function fieldBox(k) { return document.querySelector('.auf-f[data-field="' + k + '"], [data-field="' + k + '"]'); }
    function plural(n, one, many) { return intf.format(n) + ' ' + (n === 1 ? one : many); }

    // ---------- estado ----------
    var V0 = C.values || {};
    var vals = {
        name: S(V0.name), desc: S(V0.desc), tipo: V0.tipo === 'dinamica' ? 'dinamica' : 'manual',
        chEnt: !!V0.chEnt, chCor: !!V0.chCor, chCli: !!V0.chCli, match: V0.match === 'any' ? 'any' : 'all',
        rStage: S(V0.rStage), rCanal: S(V0.rCanal), rTag: S(V0.rTag), rResp: S(V0.rResp), rAct: S(V0.rAct), rCli: S(V0.rCli),
        members: (V0.members || []).map(Number), sync: !!V0.sync, list: S(V0.list) || (V0.sync ? '__nueva' : '')
    };
    /** Filas de miembros conocidas (las guardadas + las que se agregan con F4), por id de lead (los clientes, con id negativo). */
    var ROWS = {};
    (C.members || []).forEach(function (r) { var k = r.lead_id || (r.id < 0 ? r.id : 0); if (k) ROWS[k] = r; });
    var SAMPLE = vals.tipo === 'manual' ? [] : (C.members || []);
    function read() { return JSON.parse(JSON.stringify(vals)); }
    function key(v) {
        var o = Object.assign({}, v, { name: v.name.trim(), desc: v.desc.trim(), members: v.members.slice().sort(function (a, b) { return a - b; }) });
        if (o.tipo === 'manual') RULE_KEYS.slice(3).forEach(function (k) { o[k] = ''; });
        return JSON.stringify(o);
    }
    function write(v) { vals = JSON.parse(JSON.stringify(v)); paint(); afterChange(true); }
    var manual = function () { return vals.tipo === 'manual'; };
    var corTouched = vals.chCor;

    function setSwitch(k, on) {
        var b = $('fld-' + k);
        if (!b) return;
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        var l = b.querySelector('[data-sw-label]');
        if (l) l.textContent = on ? b.getAttribute('data-on') : b.getAttribute('data-off');
    }
    function many(v) { return S(v).split(',').filter(Boolean); }
    // ---------- campos de varios valores (chips + lupa con casillas) ----------
    function multiBox(k) { return document.querySelector('[data-auf-multi="' + k + '"]'); }
    function multiOpts(w) { try { return JSON.parse(w.getAttribute('data-opts') || '[]'); } catch (x) { return []; } }
    function paintMulti(k) {
        var w = multiBox(k);
        if (!w) return;
        var names = {};
        multiOpts(w).forEach(function (o) { names[o.id] = o.label; });
        var ids = many(vals[k]);
        $('fld-' + k).value = vals[k];
        w.querySelector('[data-multi-chips]').innerHTML = ids.map(function (id) {
            var l = names[id] || '#' + id;
            return '<span class="sap-chip"><span class="sap-chip__label" title="' + esc(l) + '">' + esc(l) + '</span>' +
                (EDITING ? '<button type="button" class="sap-chip__x" data-multi-x="' + esc(id) + '" aria-label="Quitar ' + esc(l) + '">×</button>' : '') + '</span>';
        }).join('') || '<span class="sap-f4__placeholder" style="color:var(--sap-text-faint)">' + esc(w.getAttribute('data-ph')) + '</span>';
    }
    function setMulti(k, ids) { vals[k] = ids.join(','); paintMulti(k); afterChange(); }
    function openMulti(k) {
        var w = multiBox(k), title = w.getAttribute('data-title');
        SAP.f4.open({
            title: title, multi: true, selected: many(vals[k]), clearLabel: 'Quitar todo',
            data: { columns: [{ key: 'label', label: title }], rows: multiOpts(w), meta: { placeholder: 'Buscar…' } },
            onSelect: function (rows) { setMulti(k, rows.map(function (r) { return String(r.id); })); },
            onClear: function () { setMulti(k, []); },
            onClose: function () { var c = w.querySelector('[data-multi-chips]'); if (c) c.focus(); }
        });
    }
    function paint() {
        TEXTS.concat(SELECTS).forEach(function (k) { var i = $('fld-' + k); if (i && i.value !== vals[k]) i.value = vals[k]; });
        MULTIS.forEach(paintMulti);
        SWITCHES.forEach(function (k) { setSwitch(k, vals[k]); });
        paintType();
        paintHeader();
        renderMembers();
    }
    if (EDITING && form) {
        TEXTS.forEach(function (k) {
            var i = $('fld-' + k);
            if (i) i.addEventListener('input', function () { vals[k] = i.value; afterChange(); });
        });
        SELECTS.forEach(function (k) {
            var i = $('fld-' + k);
            if (!i) return;
            i.addEventListener('change', function () {
                vals[k] = i.value;
                if (k === 'list') { vals.sync = vals.list !== '' ? true : vals.sync; setSwitch('sync', vals.sync); }
                if (k === 'tipo') {
                    // Dinámica nueva: busca en las dos bandejas mientras no se haya tocado «Inbox de correo».
                    if (MODE === 'crear' && !corTouched && vals.chEnt) { vals.chCor = !manual(); setSwitch('chCor', vals.chCor); }
                    paintType(); renderMembers();
                }
                afterChange();
            });
        });
        MULTIS.forEach(function (k) {
            var w = multiBox(k);
            if (!w) return;
            paintMulti(k);
            w.addEventListener('click', function (e) {
                var x = e.target.closest('[data-multi-x]');
                if (x) { var id = x.getAttribute('data-multi-x'); setMulti(k, many(vals[k]).filter(function (v) { return v !== id; })); return; }
                openMulti(k);
            });
            w.addEventListener('keydown', function (e) {
                var onChips = e.target.hasAttribute('data-multi-chips');
                if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown') || (onChips && (e.key === 'Enter' || e.key === ' '))) { e.preventDefault(); openMulti(k); }
                else if (onChips && (e.key === 'Backspace' || e.key === 'Delete')) { e.preventDefault(); setMulti(k, many(vals[k]).slice(0, -1)); }
            });
        });
        SWITCHES.forEach(function (k) {
            var b = $('fld-' + k);
            if (b) b.addEventListener('click', function () {
                if (k === 'chCor') corTouched = true;
                vals[k] = !vals[k]; setSwitch(k, vals[k]);
                if (k === 'sync') {
                    if (vals.sync && !vals.list) { vals.list = C.listName ? String(V0.list || '') : '__nueva'; var ls = $('fld-list'); if (ls) ls.value = vals.list; }
                    if (!vals.sync) { vals.list = ''; var l2 = $('fld-list'); if (l2) l2.value = ''; }
                }
                afterChange();
            });
        });
    }

    // ---------- tipo: pestañas, textos y avance ----------
    function paintType() {
        var m = manual();
        document.querySelectorAll('[data-sap-tab][data-when]').forEach(function (b) {
            var w = b.getAttribute('data-when');
            if (!EDITING) return;
            var hide = (w === 'rules' && m) || (w === 'members' && !m);
            b.hidden = hide;
            if (hide && b.getAttribute('aria-selected') === 'true' && SAP.tabs && SAP.tabs.show) SAP.tabs.show('general');
        });
        set('aufHeadEyebrow', 'AUDIENCIA · ' + (m ? 'PERSONALIZADA MANUAL' : 'DINÁMICA POR REGLAS'));
        set('aufTypeNote', m ? 'Siguiente: Origen y canales → Miembros manuales → Destino.' : 'Siguiente: Origen y canales → Reglas → Destino.');
        set('aufOriginNote', m ? 'En una audiencia personalizada el origen limita en qué bandejas busca «Agregar desde Inbox…».' : 'El origen se guarda como reglas reales: tipo de contactos (leads, clientes o ambos) y el canal del lead (correo = Inbox de correo).');
        set('aufMbTitle', m ? 'Miembros manuales' : 'Miembros (por reglas)');
        var note = $('aufMbNote'); if (note) note.hidden = !m;
        var segs = $('aufProgSegs');
        if (segs) {
            var mseg = segs.querySelector('[data-seg="miembros"]');
            if (mseg) mseg.hidden = !m;
            segs.style.gridTemplateColumns = 'repeat(' + (m ? 3 : 2) + ', minmax(0, 1fr))';
        }
    }

    // ---------- encabezado (M.head del diseño) ----------
    function set(id, t) { var e = $(id); if (e) e.textContent = t; }
    function originText(v) {
        var ch = Object.keys(CH).filter(function (k) { return v[k]; });
        return ch.length > 1 ? 'Mixta' : (ch.length ? CH[ch[0]] : '—');
    }
    function paintHeader() {
        set('aufHeadTitle', vals.name.trim() || 'Nueva audiencia');
        set('aufNumOrigin', originText(vals));
        if (EDITING && manual()) set('aufNumMembers', intf.format(vals.members.length));
    }
    /** Crear: AVANCE por pestaña obligatoria (Datos generales, Origen y canales y, en personalizadas, Miembros). */
    function missing(tab) {
        if (tab === 'general') return vals.name.trim() ? [] : ['Nombre'];
        if (tab === 'origen') return vals.chEnt || vals.chCor || vals.chCli ? [] : ['Origen'];
        if (tab === 'miembros') return manual() && !vals.members.length ? ['Miembros'] : [];
        return [];
    }
    function paintProgress() {
        if (MODE !== 'crear') return;
        var tabs = manual() ? ['general', 'origen', 'miembros'] : ['general', 'origen'];
        var done = 0;
        tabs.forEach(function (t) {
            var miss = missing(t);
            var errN = errors.filter(function (e) { return e.tab === t; }).length;
            var ok = !miss.length && !errN;
            if (ok) done++;
            var seg = document.querySelector('#aufProg [data-seg="' + t + '"]');
            if (seg) { seg.classList.toggle('is-done', ok); seg.title = (C.tabNames[t] || t) + (ok ? ': completa' : ': faltan obligatorios'); }
            var dn = document.querySelector('[data-sap-tab="' + t + '"] [data-tab-done]');
            var dot = document.querySelector('[data-sap-tab="' + t + '"] [data-tab-dot]');
            if (dn) dn.hidden = !ok;
            if (dot) { dot.hidden = !miss.length || errN > 0; dot.title = miss.length ? 'Faltan: ' + miss.join(', ') : ''; dot.setAttribute('aria-label', dot.title || 'Pendiente'); }
        });
        set('aufProgText', done + ' de ' + tabs.length);
        var r = $('aufProgRight');
        if (r) { r.textContent = done === tabs.length ? 'Listo para guardar' : 'Faltan ' + (tabs.length - done); r.classList.toggle('is-done', done === tabs.length); }
    }

    // ---------- validación (mensajes de M.validate) ----------
    var errors = [];
    var errIdx = 0;
    var SRC_LABEL = { whatsapp: 'WhatsApp', llamada: 'Llamada', formulario: 'Formulario', manual: 'Manual', correo: 'Correo', cotizacion: 'Cotización' };
    function validate() {
        var e = [], m = manual();
        var leadRules = vals.rStage || vals.rCanal || vals.rResp || vals.rAct || vals.rCli;
        if (vals.name.trim() === '') e.push({ k: 'name', tab: 'general', msg: 'El nombre es obligatorio.' });
        else if (vals.name.trim().length > 150) e.push({ k: 'name', tab: 'general', msg: 'El nombre admite hasta 150 caracteres.' });
        if (vals.desc.length > 1000) e.push({ k: 'desc', tab: 'general', msg: 'La descripción admite hasta 1000 caracteres.' });
        if (!vals.chEnt && !vals.chCor && !vals.chCli) e.push({ k: 'chEnt', tab: 'origen', msg: 'Elige al menos un origen: Inbox de entrada, Inbox de correo o Clientes.' });
        if (!m && vals.chCli && !vals.chEnt && !vals.chCor && leadRules) e.push({ k: 'chCli', tab: 'origen', msg: 'Hay reglas de leads (etapa, canal, responsable…) y el único origen es «Clientes»: activa una bandeja o quita esas reglas.' });
        var canales = many(vals.rCanal), deEntrada = canales.filter(function (c) { return c !== 'correo'; })[0];
        if (!m && canales.indexOf('correo') !== -1 && !vals.chCor) e.push({ k: 'rCanal', tab: 'reglas', msg: 'El canal «Correo» solo existe en el Inbox de correo: actívalo en Origen y canales.' });
        if (!m && deEntrada && vals.chCor && !vals.chEnt) e.push({ k: 'rCanal', tab: 'reglas', msg: 'El canal «' + (SRC_LABEL[deEntrada] || deEntrada) + '» solo existe en el Inbox de entrada: actívalo en Origen y canales.' });
        if (!m && vals.match === 'any' && !vals.rCanal && (vals.chEnt !== vals.chCor)) e.push({ k: 'chEnt', tab: 'origen', msg: 'Con «Cualquiera de las reglas» elige las dos bandejas: una sola bandeja se guarda como regla y se sumaría a las demás.' });
        if (m && !vals.members.length) e.push({ k: 'members', tab: 'miembros', msg: 'Una audiencia personalizada necesita al menos un miembro: usa «Agregar desde Inbox…».' });
        if (vals.sync && !vals.list) e.push({ k: 'list', tab: 'destino', msg: 'Elige la lista de correo o «Crear lista nueva al sincronizar».' });
        return e;
    }
    function paintErrors() {
        document.querySelectorAll('.auf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        document.querySelectorAll('.auf-f__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
        document.querySelectorAll('#aufRoot [aria-invalid]').forEach(function (i) { i.removeAttribute('aria-invalid'); });
        errors.forEach(function (er) {
            var f = fieldBox(er.k);
            if (f && f.classList.contains('auf-f')) f.classList.add('has-err');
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
        var box = $('aufErr');
        if (!box) return;
        if (!errors.length) { box.hidden = true; return; }
        var tabs = errors.map(function (x) { return C.tabNames[x.tab] || x.tab; }).filter(function (t, i, a) { return a.indexOf(t) === i; });
        $('aufErrText').textContent = errors.length === 1
            ? 'No se guardó: 1 error en la pestaña ' + tabs[0] + ' — ' + errors[0].msg
            : 'No se guardó: ' + errors.length + ' errores en ' + tabs.join(', ') + '. Guardar revisa todas las pestañas.';
        $('aufErrNext').hidden = errors.length < 2;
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
    var goBtn = $('aufErrGo'); if (goBtn) goBtn.addEventListener('click', function () { goError(errIdx); });
    var nextBtn = $('aufErrNext'); if (nextBtn) nextBtn.addEventListener('click', function () { goError(errIdx + 1); });

    // ---------- cambios, deshacer / rehacer ----------
    var baseKey = key(read());
    var past = [], future = [], lastSnap = JSON.stringify(read()), tSnap = null;
    function isDirty() { return EDITING && key(read()) !== baseKey; }
    function afterChange(fromHistory) {
        if (!EDITING) return;
        if (errors.length) { errors = validate(); paintErrors(); }
        paintHeader();
        paintProgress();
        schedulePreview();
        var d = isDirty();
        if (SAP.dirty) SAP.dirty.set(d);
        var sub = $('aufEditSub');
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

    // ---------- vista previa de las reglas (POST vista-previa) ----------
    var pvTimer = null, pvKey = '';
    function schedulePreview() {
        if (!EDITING || manual() || !$('aufPreview')) return;
        var k = JSON.stringify(RULE_KEYS.map(function (x) { return vals[x]; }));
        if (k === pvKey) return;
        clearTimeout(pvTimer);
        pvTimer = setTimeout(function () { runPreview(k); }, 300);
    }
    function runPreview(k) {
        pvKey = k;
        var box = $('aufPvRows');
        if (box) box.classList.add('auf-pvload');
        var body = { extra: C.extra || [] };
        RULE_KEYS.forEach(function (x) { body[x] = vals[x]; });
        SAP.fetchJson(C.previewUrl, { method: 'POST', body: body }).then(function (r) {
            if (box) box.classList.remove('auf-pvload');
            if (!r.ok || !r.data || k !== pvKey) return;
            var d = r.data;
            set('aufPvTitle', 'Vista previa · ' + intf.format(d.total) + ' miembros coinciden');
            var rows = [['Miembros que coinciden', intf.format(d.total), 'is-ok'], ['Inbox de entrada', intf.format(d.ent)], ['Inbox de correo', intf.format(d.cor)], ['Clientes', intf.format(d.cli)], ['Con correo (para la lista)', intf.format(d.email)]]
                .concat((d.sample || []).map(function (m) { return ['· ' + m.name, m.type]; }));
            box.innerHTML = rows.map(function (x) { return '<div class="auf-kv__row"><span class="auf-kv__k">' + esc(x[0]) + '</span><span class="auf-kv__v ' + (x[2] || '') + '">' + esc(x[1]) + '</span></div>'; }).join('');
        });
    }

    // ---------- Miembros (AUD-EXT) ----------
    var mbPicks = [], mbCh = '';
    function memberList() {
        if (manual() && EDITING) return vals.members.map(function (id) { return ROWS[id]; }).filter(Boolean);
        if (manual()) return (C.members || []);
        return EDITING ? [] : SAMPLE;
    }
    function renderMembers() {
        var host = $('aufMbTable');
        if (!host) return;
        var m = manual();
        var canEdit = EDITING && m;
        var all = memberList();
        var inCh = function (l) { return !mbCh || (mbCh === 'wa' ? !!l.wa : !!l.email); };
        var vis = all.filter(inCh);
        mbPicks = mbPicks.filter(function (id) { return all.some(function (l) { return l.id === id; }); });
        var total = m ? (EDITING ? all.length : (C.mb ? C.mb.total : all.length)) : (C.mb ? C.mb.total : C.count);
        var nEmail = m && !EDITING && C.mb ? C.mb.with_email : all.filter(function (l) { return l.email; }).length;
        var nWa = m && !EDITING && C.mb ? C.mb.with_wa : all.filter(function (l) { return l.wa; }).length;

        set('aufMbMeta', m ? plural(total, 'miembro agregado a mano', 'miembros agregados a mano')
            : (EDITING ? 'Los miembros salen de las reglas: mira la vista previa en Reglas' : 'Muestra · ' + intf.format(total) + ' coinciden en total'));

        var bar = $('aufMbBar');
        var chips = [['', 'Todos', all.length], ['wa', 'Con WhatsApp', all.filter(function (l) { return l.wa; }).length], ['mail', 'Con correo', all.filter(function (l) { return l.email; }).length]];
        bar.innerHTML = (canEdit
            ? '<button type="button" class="auf-mb__add" id="fld-members" data-mb="add" aria-haspopup="dialog" title="Abre la ayuda de búsqueda (F4) sobre los leads del Inbox de entrada y del Inbox de correo">' + svg(I.plus) + 'Agregar desde Inbox…</button>' +
              '<button type="button" class="auf-mb__rm" data-mb="remove"' + (mbPicks.length ? '' : ' disabled') + ' title="' + (mbPicks.length ? 'Quita a los seleccionados de la audiencia (no borra el lead ni el cliente)' : 'Selecciona uno o más miembros para quitarlos') + '">' + svg(I.minus) + (mbPicks.length ? 'Quitar (' + mbPicks.length + ')' : 'Quitar') + '</button>' +
              '<span class="auf-mb__sep" aria-hidden="true"></span>'
            : '') +
            chips.map(function (c) { return '<button type="button" class="auf-pchip" data-mbch="' + c[0] + '" aria-pressed="' + (mbCh === c[0]) + '">' + esc(c[1]) + ' <b>' + c[2] + '</b></button>'; }).join('') +
            '<span class="auf-mb__sel">' + esc(canEdit ? (mbPicks.length ? mbPicks.length + ' seleccionados' : 'Marca la casilla para quitar') : (m ? 'Clic en el nombre abre la conversación en su bandeja' : 'Se recalcula cada 5 min como máximo')) + '</span>';

        if (!vis.length) {
            var t, s;
            if (m) {
                t = all.length ? 'Ningún miembro con este filtro' : 'Sin miembros todavía';
                s = all.length ? 'Quita el filtro de canal para ver a todos.' : (canEdit ? 'Usa «Agregar desde Inbox…» para elegir leads del Inbox de entrada o del Inbox de correo.' : 'Edita la audiencia para agregar leads desde las bandejas.');
            } else if (EDITING) {
                t = 'Los miembros salen de las reglas'; s = 'Guarda para ver la tabla de miembros; la vista previa de Reglas muestra cuántos coinciden.';
            } else {
                t = all.length ? 'Ningún miembro con este filtro' : 'Ningún lead coincide'; s = all.length ? 'Quita el filtro de canal para ver a todos.' : 'Ajusta las reglas para ver coincidencias.';
            }
            host.innerHTML = '<div class="auf-mb__empty"><b>' + esc(t) + '</b><span>' + esc(s) + '</span></div>';
        } else {
            var allOn = canEdit && vis.every(function (l) { return mbPicks.indexOf(l.id) >= 0; });
            var head = ['Nombre · empresa', 'Canal', 'Bandeja', 'Correo', 'WhatsApp', 'Etapa', 'Último mensaje', m ? 'Agregado' : 'Origen'];
            host.innerHTML = '<div class="auf-mt"><table><thead><tr><th scope="col" class="auf-mt__ck">' +
                (canEdit ? '<input type="checkbox" data-mb="all"' + (allOn ? ' checked' : '') + ' aria-label="Seleccionar todos los miembros">' : '') + '</th>' +
                head.map(function (h) { return '<th scope="col">' + esc(h) + '</th>'; }).join('') + '</tr></thead><tbody>' +
                vis.map(function (l, i) {
                    var ck = mbPicks.indexOf(l.id) >= 0;
                    return '<tr class="' + (ck ? 'is-ck' : '') + '"><th scope="row">' +
                        (canEdit ? '<input type="checkbox" data-mbpick="' + esc(l.id) + '"' + (ck ? ' checked' : '') + ' aria-label="Seleccionar ' + esc(l.name) + '">' : '<span>' + (i + 1) + '</span>') + '</th>' +
                        '<td>' + (l.url && !EDITING ? '<a class="auf-mt__name" href="' + esc(l.url) + '">' + esc(l.name) + '</a>' : '<span class="auf-mt__name">' + esc(l.name) + '</span>') + '<span class="auf-mt__co"> · ' + esc(l.company || '—') + '</span></td>' +
                        '<td><span class="auf-canal" style="color:' + esc(l.cFg) + ';background:' + esc(l.cBg) + '"><span class="auf-canal__dot" style="background:' + esc(l.cDot) + '"></span>' + esc(l.canal) + '</span></td>' +
                        '<td>' + esc(l.inbox) + '</td>' +
                        '<td><span class="auf-mt__mono' + (l.email ? '' : ' is-none') + '">' + esc(l.email || 'sin correo') + '</span></td>' +
                        '<td><span class="auf-mt__mono' + (l.wa ? '' : ' is-dim') + '">' + esc(l.wa || 'sin WhatsApp') + '</span></td>' +
                        '<td class="auf-mt__stage">' + esc(l.stage || '—') + '</td>' +
                        '<td class="auf-mt__last" title="' + esc(l.last) + '"><b>' + esc(l.lastAt || '') + '</b> ' + esc(l.last || '—') + '</td>' +
                        '<td>' + esc(l.added || (m ? 'hoy · sin guardar' : 'Por regla')) + '</td></tr>';
                }).join('') + '</tbody></table></div>';
        }
        var foot = $('aufMbFoot');
        foot.innerHTML = '<b>' + esc(intf.format(total) + ' miembros') + '</b><span>' + esc('Con correo: ' + nEmail + ' · Con WhatsApp: ' + nWa + (m ? '' : ' (en la muestra)')) + '</span>' +
            (C.mb && C.mb.manual && !EDITING && C.mb.total > all.length ? '<span>Se muestran los ' + all.length + ' más recientes</span>' : '');
    }
    var mbHost = $('aufMembers');
    if (mbHost) {
        mbHost.addEventListener('click', function (e) {
            var c = e.target.closest('[data-mbch]');
            if (c) { mbCh = c.getAttribute('data-mbch'); renderMembers(); return; }
            var b = e.target.closest('[data-mb]');
            if (!b || b.tagName === 'INPUT') return;
            if (b.getAttribute('data-mb') === 'add') openInbox();
            if (b.getAttribute('data-mb') === 'remove' && mbPicks.length) {
                var n = mbPicks.length;
                vals.members = vals.members.filter(function (id) { return mbPicks.indexOf(id) < 0; });
                mbPicks = [];
                renderMembers(); afterChange();
                SAP.status(n + (n === 1 ? ' miembro quitado' : ' miembros quitados') + ' · el lead o cliente no se borra · Guarda para aplicar', 'warn');
            }
        });
        mbHost.addEventListener('change', function (e) {
            var p = e.target.closest('[data-mbpick]');
            if (p) {
                var id = +p.getAttribute('data-mbpick');
                mbPicks = p.checked ? mbPicks.concat([id]) : mbPicks.filter(function (x) { return x !== id; });
                renderMembers(); return;
            }
            if (e.target.matches('[data-mb="all"]')) {
                var vis = memberList().filter(function (l) { return !mbCh || (mbCh === 'wa' ? !!l.wa : !!l.email); });
                mbPicks = e.target.checked ? vis.map(function (l) { return l.id; }) : [];
                renderMembers();
            }
        });
    }

    // ---------- «Agregar desde Inbox (F4)» ----------
    function openInbox() {
        if (!EDITING || !manual()) return;
        var st = { q: '', ch: '', open: true, picks: [], rows: [], chans: [], total: 0, limit: 100, seq: 0 };
        var prev = document.activeElement;
        var back = document.createElement('div');
        back.className = 'auf-ib-back';
        var anyOrigin = vals.chEnt || vals.chCor;
        var sub = (anyOrigin ? 'Origen: ' + [vals.chEnt ? 'Inbox de entrada' : '', vals.chCor ? 'Inbox de correo' : ''].filter(Boolean).join(' + ') : 'Sin origen elegido: se muestran las dos bandejas') + ' · clic marca · varios a la vez';
        back.innerHTML = '<section class="auf-ib" role="dialog" aria-modal="true" aria-labelledby="auf-ib-t">' +
            '<div class="auf-ib__head"><h2 id="auf-ib-t">Agregar desde Inbox (F4)</h2><span class="auf-ib__sub" title="' + esc(sub) + '">' + esc(sub) + '</span>' +
            '<button type="button" class="auf-ib__x" data-ib="close" aria-label="Cerrar">×</button></div>' +
            '<div class="auf-ib__tools"><span class="auf-ib__q">' + svg(I.search, 15) + '<input type="search" data-ib-q placeholder="Buscar nombre, empresa, correo o teléfono…" aria-label="Buscar leads del Inbox"></span>' +
            '<div class="auf-ib__chans" role="group" aria-label="Filtrar por canal" data-ib-chans></div>' +
            '<label class="auf-ib__open"><input type="checkbox" data-ib-open checked>Solo conversaciones abiertas</label></div>' +
            '<div class="auf-ib__grid"><div class="auf-mt" data-ib-table><div class="auf-ib__none">Buscando leads…</div></div>' +
            '<div class="auf-ib__count"><b role="status" data-ib-count></b><span>Los cerrados se ocultan con «Solo conversaciones abiertas»</span></div></div>' +
            '<div class="auf-ib__foot"><span class="auf-ib__warn" data-ib-warn>Marca uno o más leads.</span>' +
            '<button type="button" class="auf-ib__cancel" data-ib="close">Cancelar</button>' +
            '<button type="button" class="auf-ib__add" data-ib="add" disabled>Agregar</button></div></section>';
        document.body.appendChild(back);
        var q = function (s) { return back.querySelector(s); };
        var qIn = q('[data-ib-q]');
        setTimeout(function () { qIn.focus(); }, 0);

        function close(silent) {
            back.remove();
            document.removeEventListener('keydown', onKey, true);
            if (!silent) SAP.status('No se agregó ningún lead', 'info');
            if (prev && prev.focus) prev.focus();
        }
        function onKey(e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
            if (e.key === 'Tab') {
                var f = Array.prototype.slice.call(back.querySelectorAll('button:not([disabled]),input:not([disabled])')).filter(function (x) { return x.offsetParent !== null; });
                if (!f.length) return;
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
            }
        }
        document.addEventListener('keydown', onKey, true);
        back.addEventListener('mousedown', function (e) { if (e.target === back) close(); });

        function load() {
            var seq = ++st.seq;
            var p = new URLSearchParams();
            if (st.q.trim()) p.set('q', st.q.trim());
            if (st.ch) p.set('ch', st.ch);
            if (st.open) p.set('open', '1');
            if (vals.chEnt) p.set('ent', '1');
            if (vals.chCor) p.set('cor', '1');
            vals.members.forEach(function (id) { p.append('members[]', id); });
            SAP.fetchJson(C.f4Url + '?' + p.toString()).then(function (r) {
                if (seq !== st.seq) return;
                if (!r.ok || !r.data) { q('[data-ib-table]').innerHTML = '<div class="auf-ib__none">No se pudieron cargar los leads.</div>'; return; }
                st.rows = r.data.rows || []; st.chans = r.data.chans || []; st.total = r.data.total || 0; st.limit = r.data.limit || 100;
                st.rows.forEach(function (l) { if (!ROWS[l.id]) ROWS[l.id] = l; });
                draw();
            });
        }
        function draw() {
            q('[data-ib-chans]').innerHTML = st.chans.map(function (c) {
                var on = st.ch === c.value;
                return '<button type="button" class="auf-pchip" data-ib-ch="' + esc(c.value) + '" aria-pressed="' + on + '"' + (c.allowed ? '' : ' disabled') + ' title="' + esc(c.tip) + '">' + esc(c.label) + ' <b>' + c.n + '</b></button>';
            }).join('');
            var free = st.rows.filter(function (l) { return !l.member; });
            var allOn = free.length > 0 && free.every(function (l) { return st.picks.indexOf(l.id) >= 0; });
            if (!st.rows.length) {
                q('[data-ib-table]').innerHTML = '<div class="auf-ib__none">No hay leads con estos filtros. Cambia el canal o la búsqueda.</div>';
            } else {
                q('[data-ib-table]').innerHTML = '<table role="grid" aria-label="Leads del Inbox"><thead><tr><th scope="col" class="auf-mt__ck"><input type="checkbox" data-ib-all' + (allOn ? ' checked' : '') + ' aria-label="Seleccionar todos los leads visibles"></th>' +
                    ['Lead · empresa', 'Canal', 'Bandeja', 'Etapa', 'Contacto', 'Último mensaje'].map(function (h) { return '<th scope="col">' + h + '</th>'; }).join('') + '</tr></thead><tbody>' +
                    st.rows.map(function (l) {
                        var isMem = !!l.member, ck = isMem || st.picks.indexOf(l.id) >= 0;
                        return '<tr data-ib-row="' + l.id + '" aria-selected="' + ck + '" class="' + (isMem ? 'is-mem' : (ck ? 'is-ck' : '')) + '">' +
                            '<th scope="row"><input type="checkbox" data-ib-pick="' + l.id + '"' + (ck ? ' checked' : '') + (isMem ? ' disabled' : '') + ' aria-label="' + esc(isMem ? l.name + ': ya es miembro' : 'Agregar a ' + l.name) + '"></th>' +
                            '<td><span class="auf-mt__name">' + esc(l.name) + '</span><span class="auf-mt__co"> · ' + esc(l.company || '—') + '</span></td>' +
                            '<td><span class="auf-canal" style="color:' + esc(l.cFg) + ';background:' + esc(l.cBg) + '"><span class="auf-canal__dot" style="background:' + esc(l.cDot) + '"></span>' + esc(l.canal) + '</span></td>' +
                            '<td>' + esc(l.inbox) + '</td><td class="auf-mt__stage">' + esc(l.stage || '—') + '</td><td>' + esc(l.contact) + '</td>' +
                            '<td class="auf-mt__last" title="' + esc(isMem ? 'Ya es miembro de esta audiencia' : l.last) + '"><b>' + esc(l.lastAt || '') + '</b> ' + esc(isMem ? 'Ya es miembro de esta audiencia' : (l.last || '—')) + '</td></tr>';
                    }).join('') + '</tbody></table>';
            }
            q('[data-ib-count]').textContent = plural(st.total, 'lead', 'leads') + (st.total > st.rows.length ? ' (se muestran ' + st.rows.length + ')' : '') + ' · ' + st.picks.length + ' marcados';
            var noMail = st.picks.filter(function (id) { var l = ROWS[id]; return l && !l.email; }).length;
            var warn = q('[data-ib-warn]');
            warn.textContent = st.picks.length ? (noMail ? noMail + ' de los marcados no tienen correo: entran a la audiencia pero no a la lista de correo.' : 'Todos los marcados tienen correo.') : 'Marca uno o más leads.';
            warn.classList.toggle('is-warn', noMail > 0);
            var add = q('[data-ib="add"]');
            add.disabled = !st.picks.length;
            add.textContent = st.picks.length ? 'Agregar ' + st.picks.length + (st.picks.length === 1 ? ' lead' : ' leads') : 'Agregar';
        }
        function toggle(id) {
            var l = st.rows.filter(function (x) { return x.id === id; })[0];
            if (!l || l.member) return;
            st.picks = st.picks.indexOf(id) >= 0 ? st.picks.filter(function (x) { return x !== id; }) : st.picks.concat([id]);
            draw();
        }
        var tq = null;
        qIn.addEventListener('input', function () { st.q = qIn.value; clearTimeout(tq); tq = setTimeout(load, 250); });
        q('[data-ib-open]').addEventListener('change', function (e) { st.open = e.target.checked; load(); });
        back.addEventListener('click', function (e) {
            var b = e.target.closest('[data-ib]');
            if (b) {
                if (b.getAttribute('data-ib') === 'close') { close(); return; }
                if (b.getAttribute('data-ib') === 'add' && st.picks.length) {
                    var n = st.picks.length;
                    vals.members = vals.members.concat(st.picks.filter(function (id) { return vals.members.indexOf(id) < 0; }));
                    st.picks.forEach(function (id) { if (ROWS[id]) ROWS[id] = Object.assign({}, ROWS[id], { added: 'hoy · sin guardar' }); });
                    close(true);
                    renderMembers(); afterChange();
                    if (errors.length) { errors = validate(); paintErrors(); }
                    SAP.status(n + (n === 1 ? ' lead agregado' : ' leads agregados') + ' desde el Inbox · Guarda para aplicar', 'ok');
                }
                return;
            }
            var ch = e.target.closest('[data-ib-ch]');
            if (ch && !ch.disabled) { st.ch = ch.getAttribute('data-ib-ch'); load(); return; }
            if (e.target.matches('[data-ib-all]')) {
                var free = st.rows.filter(function (l) { return !l.member; }).map(function (l) { return l.id; });
                st.picks = e.target.checked ? st.picks.concat(free.filter(function (id) { return st.picks.indexOf(id) < 0; })) : st.picks.filter(function (id) { return free.indexOf(id) < 0; });
                draw(); return;
            }
            var pk = e.target.closest('[data-ib-pick]');
            if (pk) { e.preventDefault(); toggle(+pk.getAttribute('data-ib-pick')); return; }
            var tr = e.target.closest('[data-ib-row]');
            if (tr) toggle(+tr.getAttribute('data-ib-row'));
        });
        load();
    }

    // ---------- guardar ----------
    function payload() {
        var p = { name: vals.name.trim(), desc: vals.desc.trim(), tipo: vals.tipo, sync: vals.sync, list: vals.list, members: manual() ? vals.members : [], extra: C.extra || [] };
        RULE_KEYS.forEach(function (k) { p[k] = vals[k]; });
        return p;
    }
    var saving = false;
    function save() {
        if (saving || !EDITING) return Promise.resolve(false);
        errors = validate();
        paintErrors(); paintProgress();
        if (errors.length) {
            $('aufOk').hidden = true;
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
                var tabs = r.data.tabs || {};
                Object.keys(r.data.errors || {}).forEach(function (k) {
                    errors.push({ k: k, tab: tabs[k] || 'general', msg: r.data.errors[k][0] });
                });
                paintErrors(); paintProgress();
                if (errors.length) goError(0);
                SAP.status(r.data.message || 'No se guardó: corrige los campos marcados', 'bad');
                return false;
            }
            if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo guardar la audiencia.', 'bad'); return false; }
            var d = r.data;
            if (SAP.dirty) SAP.dirty.set(false);
            baseKey = key(read());
            try { sessionStorage.setItem('auf-saved', JSON.stringify({ id: d.id, text: d.message + ' · ' + hhmm() })); } catch (x) {}
            location.href = d.url;
            return true;
        }, function () { saving = false; SAP.status('Sin conexión: no se guardó.', 'bad'); return false; });
    }
    function showOk(text) {
        var box = $('aufOk'); if (!box) return;
        $('aufOkText').textContent = text;
        $('aufOkVer').hidden = true;
        var otro = $('aufOkOtro');
        otro.hidden = !(MODE === 'ver' && C.canEdit); otro.onclick = function () { location.href = C.createUrl; };
        box.hidden = false;
        $('aufErr').hidden = true;
    }
    try {
        var saved = JSON.parse(sessionStorage.getItem('auf-saved') || 'null');
        if (saved && saved.id === C.id) {
            sessionStorage.removeItem('auf-saved');
            showOk(saved.text);
            setTimeout(function () { SAP.status(saved.text, 'ok'); }, 0);
        }
    } catch (x) {}

    // ---------- salir / cancelar ----------
    var LEAVE = { title: 'Tienes cambios sin guardar', message: 'Si sales ahora se pierden los cambios de la audiencia (incluidos los miembros agregados o quitados). Guárdalos antes con «Guardar» o sigue editando.' };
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
                b.setAttribute('data-auf-href', b.getAttribute('data-sap-href'));
                b.removeAttribute('data-sap-href');
            });
        });
    }
    function hrefOf(id) { var b = document.querySelector('[data-sap-action="' + id + '"]'); return b && (b.getAttribute('data-auf-href') || b.getAttribute('data-sap-href')); }

    // ---------- Duplicar, Sincronizar, Usar en campaña, Exportar, Eliminar ----------
    function copy() { if (C.id) leave(C.createUrl + '?copiar=' + encodeURIComponent(C.id)); }
    function sync() {
        if (!C.syncUrl || EDITING) { SAP.status('Sincronizar: guarda primero', 'warn'); return; }
        if (!C.count) { SAP.status('«' + vals.name + '» no tiene miembros: no hay nada que sincronizar', 'warn'); return; }
        SAP.status('Sincronizando «' + vals.name + '»…', 'info');
        SAP.fetchJson(C.syncUrl, { method: 'POST', body: {} }).then(function (r) {
            var msg = (r.data && r.data.message) || (r.ok ? 'Lista de correo sincronizada.' : 'No se pudo sincronizar.');
            if (!r.ok) { SAP.status(msg, 'warn'); return; }
            try { sessionStorage.setItem('auf-saved', JSON.stringify({ id: C.id, text: msg })); } catch (x) {}
            location.reload();
        });
    }
    function campaign() {
        if (!C.listName) { SAP.status('Usar en campaña: primero sincroniza para tener una lista de correo', 'warn'); return; }
        if (!C.campaignsUrl) { SAP.status('Email Marketing no está disponible.', 'warn'); return; }
        location.href = C.campaignsUrl;
    }
    function download(url) {
        var a = document.createElement('a'); a.href = url; a.setAttribute('download', ''); a.style.display = 'none';
        document.body.appendChild(a); a.click(); a.remove();
    }
    function openDelete() {
        if (!C.id) return;
        if (!window.AudiencesDelete) { SAP.status('El diálogo Eliminar no está disponible.', 'warn'); return; }
        window.AudiencesDelete.open({
            ids: [C.id],
            onDone: function (res) { if (res && res.deleted && res.deleted.length) location.href = C.listUrl; }
        });
    }

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        switch (id) {
            case 'save': save(); break;
            case 'undo': undo(); break;
            case 'redo': redo(); break;
            case 'cancel': leave(MODE === 'editar' ? C.showUrl : C.listUrl); break;
            case 'back': leave(hrefOf('back') || (MODE === 'editar' ? C.showUrl : C.listUrl)); break;
            case 'view': leave(hrefOf('view') || C.showUrl); break;
            case 'search': leave(hrefOf('search') || C.listUrl); break;
            case 'create': leave(C.createUrl); break;
            case 'copy': copy(); break;
            case 'sync': sync(); break;
            case 'campaign': campaign(); break;
            case 'export':
                if (!C.exportUrl) break;
                download(e.detail.menuId === 'csv-match' ? C.exportMatchUrl : C.exportUrl);
                SAP.status('Descargando ' + (e.detail.menuId === 'csv-match' ? 'CSV · Google Ads / Meta' : 'CSV · Lista completa'), 'ok');
                break;
            case 'refresh': if (isDirty()) askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.reload(); } }); else location.reload(); break;
            case 'print': window.print(); break;
            case 'more': if (e.detail.menuId === 'print') window.print(); break;
            case 'delete': openDelete(); break;
        }
    });
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(); });
    document.addEventListener('keydown', function (e) {
        if (!EDITING || document.querySelector('.sap-backdrop') || document.querySelector('.aud-back') || document.querySelector('.auf-ib-back')) return;
        if (e.key === 'Escape' && SAP.actions) { e.preventDefault(); SAP.actions.trigger('cancel'); }
        if (e.key === 'F4' && manual()) { e.preventDefault(); openInbox(); }
    });

    // ---------- arranque ----------
    paint();
    paintProgress();
    paintHistory();
    if (EDITING) afterChange(true);
    if (SAP.statusHint) SAP.statusHint(EDITING ? 'F4 abre «Agregar desde Inbox…» en las personalizadas · Guardar (Ctrl+S) revisa todas las pestañas' : 'Ficha en modo ver · Editar (Ctrl+E) para cambiar datos');
})();
