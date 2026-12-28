/*
 * «Agregar a audiencia…» del Inbox de correo / Inbox de entrada v2 (InboxEntrada-vista / InboxCorreo-vista, bloque
 * «Agregar a audiencia»):
 *  - botón «+ Agregar a audiencia…» en el encabezado de la Ficha del lead;
 *  - chip «Seleccionar»: la lista pasa a selección múltiple (casilla sobre el avatar) con la barra
 *    «N leads seleccionados · Marcar los N · Agregar a audiencia…»;
 *  - diálogo «¿A qué audiencia?»: «Audiencia existente» (solo personalizadas aceptan; las dinámicas se ven
 *    deshabilitadas) o «Nueva audiencia personalizada».
 * leads-inbox.js pinta la lista y la ficha y avisa con el evento `lvi:rendered`; aquí solo se agregan piezas.
 * Datos: admin.leads-v2.audiences.options / .add (InboxAudienceController). Solo se carga con el interruptor encendido.
 */
(function () {
    'use strict';
    var LI = window.LeadsInbox;
    var host = document.querySelector('[data-lvi-aud]');
    if (!LI || !host) return;
    var root = LI.root;
    var SAP = window.SAP || {};
    var CFG = {};
    try { CFG = JSON.parse(host.getAttribute('data-lvi-aud-cfg') || '{}'); } catch (e) { CFG = {}; }
    var dlg = root.querySelector('[data-aud-dlg]');
    var form = dlg.querySelector('[data-aud-form]');
    var inboxName = CFG.inbox || (LI.box === 'correo' ? 'Inbox de correo' : 'Inbox de entrada');

    var A = { sel: false, picks: [], m: null, data: null, seq: 0, busy: false };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function strip(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function tpl(name) { var t = host.querySelector('[data-aud-tpl="' + name + '"]'); return t.content.firstElementChild.cloneNode(true); }
    function $(sel, r) { return (r || root).querySelector(sel); }
    function $$(sel, r) { return Array.prototype.slice.call((r || root).querySelectorAll(sel)); }
    function status(tone, text) {
        // Barra de estado como el diseño; en el Embudo (embed) no hay barra y say() usa el aviso flotante.
        if (LI.say) LI.say(tone, text);
    }
    function listIds() { return LI.rows().map(function (r) { return r.id; }); }
    function go(url) {
        if (!url) return;
        if (LI.leavesFrame && LI.leavesFrame()) window.top.location.href = url;
        else if (LI.navigate) LI.navigate(url);
        else window.location.href = url;
    }

    // ── piezas en la lista y la ficha ───────────────────────────────────
    function applyListTop() {
        var top = $('[data-lvi-list-top]');
        if (!top) return;
        var first = top.querySelector('[data-a="chip"]');
        var chips = first && first.parentElement;
        if (!chips) return;
        var chip = chips.querySelector('[data-aud-sel]');
        if (!chip) { chip = tpl('chip'); chips.appendChild(chip); }
        chip.classList.toggle('is-on', A.sel);
        chip.setAttribute('aria-pressed', A.sel ? 'true' : 'false');
        chip.textContent = A.sel ? 'Cancelar selección' : 'Seleccionar';

        var bar = top.querySelector('[data-aud-bar]');
        if (!A.sel) { if (bar) bar.remove(); return; }
        if (!bar) { bar = tpl('bar'); chips.insertAdjacentElement('afterend', bar); }
        var ids = listIds();
        var n = A.picks.filter(function (id) { return ids.indexOf(id) >= 0; }).length;
        var allOn = ids.length > 0 && ids.every(function (id) { return A.picks.indexOf(id) >= 0; });
        bar.querySelector('[data-aud-n]').textContent = n + (n === 1 ? ' lead seleccionado' : ' leads seleccionados');
        bar.querySelector('[data-aud-all]').textContent = allOn ? 'Quitar todos' : 'Marcar los ' + ids.length;
        bar.querySelector('[data-aud-bulk]').disabled = n === 0;
    }

    function applyRows() {
        $$('[data-lvi-rows] [data-a="pick"]').forEach(function (btn) {
            var av = btn.firstElementChild;
            if (!av) return;
            var ck = av.querySelector('[data-aud-ck]');
            if (!A.sel) { if (ck) ck.remove(); return; }
            if (!ck) { ck = tpl('ck'); av.insertBefore(ck, av.firstChild); }
            var on = A.picks.indexOf(Number(btn.getAttribute('data-v'))) >= 0;
            ck.classList.toggle('is-on', on);
            ck.setAttribute('aria-label', on ? 'Seleccionado' : 'Sin seleccionar');
        });
    }

    function applyHead() {
        var info = $('[data-lvi-info]');
        var head = info && info.firstElementChild;
        if (!head || !LI.selected() || head.querySelector('[data-aud-open]')) return;
        head.appendChild(tpl('head'));
    }

    // Tarjeta «Audiencias» de la Ficha (después de Etiquetas). Se pide una vez por lead y al agregarlo a otra;
    // la Ficha se vuelve a pintar seguido, así que se repone de lo ya cargado.
    var own = { id: null, list: null, err: false, seq: 0 };
    function cardBody() {
        var h;
        if (own.err) h = '<span class="lvi-aud-own__msg">No se pudieron cargar. <button type="button" class="lw-mini" data-aud-own-retry>Reintentar</button></span>';
        else if (!own.list) h = '<span class="lvi-aud-own__msg">Cargando…</span>';
        else if (!own.list.length) h = '<span class="lvi-aud-own__msg">No pertenece a ninguna audiencia.</span>';
        else h = own.list.map(function (a) {
            var tip = a.name + ' · ' + (a.tipo === 'Dinámica' ? 'Dinámica: cumple sus reglas' : 'Personalizada: agregado a mano') + (a.cust ? ' · está por su cliente' : '');
            var inner = '<span class="lvi-aud-own__name">' + esc(a.name) + (a.cust ? ' <small class="lvi-aud-own__msg" style="white-space: nowrap;">del cliente</small>' : '') + '</span><span class="lvi-aud-tipo' + (a.tipo === 'Dinámica' ? ' lvi-aud-tipo--dyn' : '') + '">' + esc(a.tipo) + '</span>';
            return a.url ? '<a class="lvi-aud-own__it" href="' + esc(a.url) + '" data-aud-own-go title="' + esc(tip) + '">' + inner + '</a>' : '<span class="lvi-aud-own__it" title="' + esc(tip) + '">' + inner + '</span>';
        }).join('');
        return '<div class="lvi-aud-own" data-aud-own>' + h + '</div>';
    }
    function applyCard() {
        var L = LI.selected();
        var info = $('[data-lvi-info]');
        if (!L || !info || !CFG.lead || !LI.card) return;
        if (own.id !== L.id) { fetchOwn(L.id); return; }
        var old = info.querySelector('[data-sec="audiencias"]');
        var n = own.list && own.list.length;
        var html = LI.card('audiencias', 'Audiencias' + (n ? ' (' + n + ')' : ''), cardBody(), true);
        if (old) { old.outerHTML = html; return; }
        var after = info.querySelector('[data-sec="etiquetas"]');
        if (after) after.insertAdjacentHTML('afterend', html);
    }
    function fetchOwn(id) {
        var seq = ++own.seq;
        if (own.id !== id) own.list = null;
        own.id = id;
        own.err = false;
        applyCard();
        SAP.fetchJson(CFG.lead.replace(/\/0$/, '/' + id) + '?box=' + encodeURIComponent(LI.box)).then(function (res) {
            if (seq !== own.seq) return;
            if (res.ok) own.list = (res.data && res.data.audiences) || []; else own.err = true;
            applyCard();
        }, function () {
            if (seq !== own.seq) return;
            own.err = true;
            applyCard();
        });
    }

    function applyAll() { applyListTop(); applyRows(); applyHead(); applyCard(); }

    root.addEventListener('lvi:rendered', function (e) {
        var p = e.detail && e.detail.part;
        if (p === 'listTop') applyListTop();
        else if (p === 'rows') { applyRows(); applyListTop(); }
        else if (p === 'info') { applyHead(); applyCard(); }
    });

    // Selección múltiple: el clic en una fila marca/desmarca en lugar de abrir la conversación.
    root.addEventListener('click', function (e) {
        if (!A.sel) return;
        var row = e.target.closest('[data-lvi-rows] [data-a="pick"]');
        if (!row) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        var id = Number(row.getAttribute('data-v'));
        A.picks = A.picks.indexOf(id) >= 0 ? A.picks.filter(function (x) { return x !== id; }) : A.picks.concat([id]);
        applyRows();
        applyListTop();
    }, true);

    root.addEventListener('click', function (e) {
        var t = e.target;
        if (t.closest('[data-aud-sel]')) {
            var was = A.sel;
            A.sel = !A.sel;
            A.picks = [];
            applyAll();
            status('note', was ? 'Selección cancelada' : 'Selección múltiple: clic en cada lead para marcarlo');
            return;
        }
        if (t.closest('[data-aud-all]')) {
            var ids = listIds();
            var allOn = ids.length > 0 && ids.every(function (id) { return A.picks.indexOf(id) >= 0; });
            A.picks = allOn ? [] : ids;
            applyRows();
            applyListTop();
            return;
        }
        if (t.closest('[data-aud-bulk]')) {
            var l = listIds();
            var picked = A.picks.filter(function (id) { return l.indexOf(id) >= 0; });
            if (!picked.length) { status('warn', 'Marca al menos un lead'); return; }
            open(picked);
            return;
        }
        var goA = t.closest('[data-aud-own-go]');
        if (goA && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); go(goA.href); return; }
        if (t.closest('[data-aud-own-retry]')) { fetchOwn(own.id); return; }
        if (t.closest('[data-aud-open]')) {
            var L = LI.selected();
            if (!L) { status('warn', 'Selecciona un lead'); return; }
            open([L.id]);
        }
    });

    // ── diálogo «¿A qué audiencia?» ─────────────────────────────────────
    function open(ids) {
        A.m = { ids: ids.slice(), mode: 'exist', pick: null, q: '', name: '', desc: '', err: '' };
        A.data = null;
        $('[data-aud-q]', dlg).value = '';
        $('[data-aud-name]', dlg).value = '';
        $('[data-aud-desc]', dlg).value = '';
        var hub = $('[data-aud-hub]', dlg);
        hub.removeAttribute('href');
        if (LI.leavesFrame && LI.leavesFrame()) hub.setAttribute('target', '_top');
        dlg.hidden = false;
        renderDlg();
        $('[data-aud-q]', dlg).focus();
        fetchOptions();
    }

    function close(silent) {
        if (!A.m) return;
        A.m = null;
        dlg.hidden = true;
        if (!silent) status('note', 'No se agregó a ninguna audiencia');
    }

    function fetchOptions() {
        var seq = ++A.seq;
        var p = new URLSearchParams();
        p.set('box', LI.box);
        A.m.ids.forEach(function (id) { p.append('lead_ids[]', id); });
        SAP.fetchJson(CFG.options + '?' + p.toString()).then(function (res) {
            if (seq !== A.seq || !A.m) return;
            if (!res.ok) { A.m.err = (res.data && res.data.message) || 'No se pudieron cargar las audiencias.'; renderDlg(); return; }
            A.data = res.data || {};
            renderDlg();
        }, function () {
            if (seq !== A.seq || !A.m) return;
            A.m.err = 'Sin conexión con el servidor.';
            renderDlg();
        });
    }

    function targets() {
        var M = A.m;
        var byId = {};
        ((A.data && A.data.leads) || []).forEach(function (l) { byId[l.id] = l; });
        var rows = {};
        LI.rows().forEach(function (r) { rows[r.id] = r; });
        var sel = LI.selected();
        if (sel) rows[sel.id] = rows[sel.id] || { id: sel.id, name: sel.name };
        return M.ids.map(function (id) {
            if (byId[id]) return byId[id];
            if (A.data) return null; // el servidor no lo ve en esta bandeja
            var r = rows[id];
            return r ? { id: id, name: r.name, ini: '', email: undefined, company: null } : null;
        }).filter(Boolean);
    }

    function initials(n) {
        var p = String(n || '').trim().split(/\s+/).filter(function (x) { return /[A-Za-zÁÉÍÓÚÑáéíóúñ]/.test(x); });
        return ((p[0] || '').charAt(0) + (p[1] || '').charAt(0)).toUpperCase() || '·';
    }

    function auds() { return (A.data && A.data.audiences) || []; }
    function picked() { var M = A.m; return auds().filter(function (a) { return a.id === M.pick; })[0] || null; }

    function renderDlg() {
        var M = A.m;
        if (!M) return;
        var tl = targets();
        var isNew = M.mode === 'new';
        var pk = picked();

        $('[data-aud-eyebrow]', dlg).textContent = tl.length === 1 ? 'Lead · ' + tl[0].name : tl.length + ' leads · ' + inboxName;
        $('[data-aud-leads]', dlg).innerHTML = tl.slice(0, 4).map(function (l) {
            var tip = (l.company || '') + (l.email === undefined ? '' : (l.email ? ' · ' + l.email : ' · sin correo'));
            return '<span class="lvi-aud-lead" title="' + esc(tip) + '"><span aria-hidden="true" class="lvi-aud-lead__ini">' + esc(l.ini || initials(l.name)) + '</span>' + esc(l.name) + '</span>';
        }).join('') + (tl.length > 4 ? '<span class="lvi-aud-more">+ ' + (tl.length - 4) + ' más</span>' : '');

        $$('[data-aud-mode]', dlg).forEach(function (b) {
            var on = b.getAttribute('data-aud-mode') === M.mode;
            b.setAttribute('aria-checked', on ? 'true' : 'false');
            if (b.getAttribute('data-aud-mode') === 'new' && !CFG.create) {
                b.disabled = true;
                b.title = 'No tienes permiso para crear audiencias';
            }
        });
        $('[data-aud-new-sub]', dlg).textContent = 'Se crea con ' + (tl.length === 1 ? 'este lead' : 'estos ' + tl.length + ' leads');
        $('[data-aud-pane="exist"]', dlg).hidden = isNew;
        $('[data-aud-pane="new"]', dlg).hidden = !isNew;

        // Hoja F4 de audiencias (filtra por nombre y origen, como el diseño).
        var hub = $('[data-aud-hub]', dlg);
        if (A.data && A.data.hub) hub.setAttribute('href', A.data.hub);
        var tbody = $('[data-aud-rows]', dlg);
        var none = $('[data-aud-none]', dlg);
        if (!A.data) {
            tbody.innerHTML = '';
            none.hidden = false;
            none.textContent = 'Cargando audiencias…';
        } else {
            var q = strip(M.q).trim();
            var rows = auds().filter(function (a) { return !q || strip(a.name + ' ' + a.origen).indexOf(q) >= 0; });
            tbody.innerHTML = rows.map(function (a) {
                var dyn = !a.accepts;
                var on = !dyn && a.id === M.pick;
                var n = a.members == null ? '—' : Number(a.members).toLocaleString('en-US');
                return '<tr data-aud-id="' + a.id + '" tabindex="0" aria-selected="' + on + '" aria-disabled="' + dyn + '" title="' + esc(dyn ? 'Las audiencias dinámicas no aceptan miembros a mano' : 'Elegir «' + a.name + '»') + '">'
                    + '<td class="lvi-aud-td-dot"><span aria-hidden="true" class="lvi-aud-dot"></span></td>'
                    + '<td><b>' + esc(a.name) + '</b><span class="lvi-aud-sub">' + esc(dyn ? 'Dinámica: sus miembros salen de reglas' : 'Creada por ' + (a.by || '—')) + '</span></td>'
                    + '<td class="lvi-aud-td-nw"><span class="lvi-aud-tipo' + (dyn ? ' lvi-aud-tipo--dyn' : '') + '">' + esc(a.tipo) + '</span></td>'
                    + '<td class="lvi-aud-td-org">' + esc(a.origen || '—') + '</td>'
                    + '<td class="lvi-aud-td-n">' + esc(n) + '</td></tr>';
            }).join('');
            none.hidden = rows.length > 0;
            none.textContent = q ? 'Ninguna audiencia con «' + M.q + '». Crea una nueva personalizada.' : 'Todavía no hay audiencias. Crea una nueva personalizada.';
        }

        // Avisos: ya miembros / sin correo.
        var notes = [];
        var dups = pk ? tl.filter(function (l) { return (pk.has || []).indexOf(l.id) >= 0; }).length : 0;
        if (!isNew && dups) notes.push(dups === tl.length ? (tl.length === 1 ? 'Este lead ya es miembro de «' + pk.name + '».' : 'Todos ya son miembros de «' + pk.name + '».') : dups + ' ya ' + (dups === 1 ? 'es miembro' : 'son miembros') + ': no se duplican.');
        var noMail = A.data ? tl.filter(function (l) { return !l.email; }).length : 0;
        if (noMail) notes.push(noMail + (noMail === 1 ? ' lead no tiene' : ' leads no tienen') + ' correo: entra' + (noMail === 1 ? '' : 'n') + ' a la audiencia pero no a la lista de correo.');
        var note = $('[data-aud-note]', dlg);
        note.hidden = !notes.length;
        note.textContent = notes.join(' ');

        var err = $('[data-aud-err]', dlg);
        err.hidden = !M.err;
        err.textContent = M.err || '';
        $('[data-aud-name]', dlg).setAttribute('aria-invalid', M.err && isNew ? 'true' : 'false');

        var ok = $('[data-aud-ok]', dlg);
        ok.textContent = isNew ? 'Crear y agregar' : (pk ? 'Agregar a «' + (pk.name.length > 24 ? pk.name.slice(0, 23) + '…' : pk.name) + '»' : 'Agregar a la audiencia');
        ok.disabled = A.busy;
    }

    function pickRow(tr) {
        var M = A.m;
        var id = Number(tr.getAttribute('data-aud-id'));
        var a = auds().filter(function (x) { return x.id === id; })[0];
        if (!a) return;
        if (!a.accepts) { M.err = '«' + a.name + '» es dinámica: sus miembros salen de reglas. Elige una personalizada o crea una nueva.'; }
        else { M.pick = a.id; M.err = ''; }
        renderDlg();
    }

    dlg.addEventListener('click', function (e) {
        var t = e.target;
        if (!A.m) return;
        if (t.closest('[data-aud-close]')) { close(); return; }
        var mode = t.closest('[data-aud-mode]');
        if (mode && !mode.disabled) {
            A.m.mode = mode.getAttribute('data-aud-mode');
            A.m.err = '';
            renderDlg();
            var f = $(A.m.mode === 'new' ? '[data-aud-name]' : '[data-aud-q]', dlg);
            if (f) f.focus();
            return;
        }
        var tr = t.closest('[data-aud-rows] tr');
        if (tr) pickRow(tr);
    });

    dlg.addEventListener('input', function (e) {
        var t = e.target;
        if (!A.m) return;
        if (t.hasAttribute('data-aud-q')) { A.m.q = t.value; renderDlg(); }
        else if (t.hasAttribute('data-aud-name')) {
            A.m.name = t.value;
            if (A.m.err) { A.m.err = ''; renderDlg(); }
        } else if (t.hasAttribute('data-aud-desc')) A.m.desc = t.value;
    });

    dlg.addEventListener('keydown', function (e) {
        if (!A.m) return;
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); return; }
        if (e.key === 'F4') { e.preventDefault(); if (A.m.mode !== 'exist') { A.m.mode = 'exist'; renderDlg(); } $('[data-aud-q]', dlg).focus(); return; }
        var tr = e.target.closest && e.target.closest('[data-aud-rows] tr');
        if (tr && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); pickRow(tr); }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        e.stopPropagation();
        save();
    });

    function save() {
        var M = A.m;
        if (!M || A.busy) return;
        var tl = targets();
        var body = { box: LI.box, lead_ids: M.ids };
        if (M.mode === 'new') {
            var name = String(M.name || '').trim();
            if (!name) { M.err = 'Escribe el nombre de la nueva audiencia.'; renderDlg(); $('[data-aud-name]', dlg).focus(); return; }
            if (auds().some(function (a) { return strip(a.name).trim() === strip(name); })) { M.err = 'Ya existe una audiencia con ese nombre: elígela en «Audiencia existente».'; renderDlg(); return; }
            body.new_name = name;
            if (String(M.desc || '').trim()) body.new_description = String(M.desc).trim();
        } else {
            var pk = picked();
            if (!pk) { M.err = 'Elige una audiencia personalizada de la lista o cambia a «Nueva audiencia personalizada».'; renderDlg(); return; }
            var add = tl.filter(function (l) { return (pk.has || []).indexOf(l.id) < 0; });
            if (A.data && !add.length) { M.err = 'No hay nada que agregar: ' + (tl.length === 1 ? 'el lead ya es miembro.' : 'todos ya son miembros.'); renderDlg(); return; }
            body.audience_id = pk.id;
        }
        A.busy = true;
        renderDlg();
        SAP.fetchJson(CFG.add, { method: 'POST', body: body }).then(function (res) {
            A.busy = false;
            if (!A.m) return;
            if (!res.ok) {
                var d = res.data || {};
                var msg = d.message;
                if (d.errors) { var k = Object.keys(d.errors)[0]; if (k) msg = [].concat(d.errors[k])[0]; }
                if (res.status === 403) msg = msg || 'No tienes permiso para esta acción.';
                if (res.status === 419) msg = 'La sesión expiró: recarga la página.';
                M.err = msg || 'No se pudo agregar a la audiencia.';
                renderDlg();
                return;
            }
            var d2 = res.data || {};
            close(true);
            A.sel = false;
            A.picks = [];
            applyAll();
            if (own.id && body.lead_ids.indexOf(own.id) >= 0) fetchOwn(own.id);
            var url = (d2.audience && d2.audience.url) || d2.hub;
            status('ok', d2.message || 'Listo.');
            if (SAP.toast) {
                SAP.toast(d2.message || 'Listo.', { tone: 'ok', action: url ? { label: 'Abrir Comunicación › Audiencias', onClick: function () { go(url); } } : null });
            }
        }, function () {
            A.busy = false;
            if (!A.m) return;
            M.err = 'Sin conexión con el servidor.';
            renderDlg();
        });
    }

    applyAll();
})();
