/*
 * Inbox de correo / Inbox de entrada v2 — portada de InboxCorreo-vista.dc.html / InboxEntrada-vista.dc.html.
 * Pinta los 3 paneles (lista, conversación, ficha) y los modales con los estilos en línea del diseño, a partir del
 * JSON de InboxDataController (mismos datos que la bandeja clásica). Las acciones van a las rutas
 * admin.leads-v2.inbox.* (que llaman a los métodos clásicos) o directo a las clásicas que ya responden JSON
 * (etiquetas, plantillas, agregar como cliente, dar seguimiento, huella en vivo). Sin frameworks; usa window.SAP.
 */
(function () {
    'use strict';
    var root = document.querySelector('[data-lvi]');
    if (!root) return;
    var SAP = window.SAP || {};
    var boot = JSON.parse(root.querySelector('[data-lvi-boot]').textContent || '{}');
    var C = boot.config || {};
    var D = boot.payload || {};
    var U = C.urls || {};
    var CAN = C.can || {};
    var isCorreo = C.box === 'correo';
    var inboxTitle = isCorreo ? 'Inbox de correo' : 'Inbox de entrada';

    // ── utilidades ──────────────────────────────────────────────────────
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function $(sel, r) { return (r || root).querySelector(sel); }
    function $$(sel, r) { return Array.prototype.slice.call((r || root).querySelectorAll(sel)); }
    function idUrl(tpl, id) { return tpl ? String(tpl).replace('__ID__', encodeURIComponent(id)) : null; }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    function initials(n) {
        var p = String(n || '').trim().split(/\s+/).filter(function (x) { return /[A-Za-zÁÉÍÓÚÑáéíóúñ]/.test(x) && !/\.$/.test(x); });
        if (!p.length) return '?';
        return (p[0][0] + (p[1] ? p[1][0] : '')).toUpperCase();
    }
    function strip(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function linkify(s) { return esc(s).replace(/(https?:\/\/[^\s<>"']+)/gi, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>'); }
    function dash(v) { return v == null || v === '' ? '—' : v; }
    function hexRgb(h) {
        h = String(h || '').replace('#', '');
        if (h.length === 3) h = h.replace(/(.)/g, '$1$1');
        var n = parseInt(h, 16);
        return isNaN(n) ? [107, 114, 128] : [(n >> 16) & 255, (n >> 8) & 255, n & 255];
    }
    /** Etiqueta con el color real del catálogo: fondo claro del mismo tono y texto oscurecido (el diseño usa pares bg/fg). */
    function tagColors(color) {
        var c = hexRgb(color);
        var fg = c.map(function (x) { return Math.round(x * 0.62); });
        return { bg: 'rgba(' + c.join(',') + ',.16)', fg: 'rgb(' + fg.join(',') + ')' };
    }

    var IC = {
        wa: 'M12 3a9 9 0 0 0-7.7 13.6L3 21l4.5-1.2A9 9 0 1 0 12 3z',
        tel: 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z',
        mail: 'M3 6h18v12H3zM3 7l9 7 9-7',
        form: 'M6 3h9l4 4v14H6zM9 12h7M9 16h7',
        manual: 'M12 5v14M5 12h14',
        all: 'M4 6h16M4 12h16M4 18h16',
        doc: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4',
        clip: 'm16 6-8.414 8.586a2 2 0 0 0 2.829 2.829l8.414-8.586a4 4 0 1 0-5.657-5.657l-8.379 8.551a6 6 0 1 0 8.485 8.485l8.379-8.551',
        gear1: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
        gear2: 'M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z',
        send1: 'M22 2L11 13', send2: 'M22 2l-7 20-4-9-9-4 20-7z',
        reply1: 'M9 14L4 9l5-5', reply2: 'M20 20v-7a4 4 0 0 0-4-4H4',
        ok: 'M20 6 9 17l-5-5', reopen: 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5', chev: 'm6 9 6 6 6-6'
    };
    var SRC = {
        whatsapp: { bg: '#22a755', icon: IC.wa }, llamada: { bg: '#2563eb', icon: IC.tel }, correo: { bg: '#64748b', icon: IC.mail },
        formulario: { bg: '#0d9488', icon: IC.form }, manual: { bg: '#f97316', icon: IC.manual }, cotizacion: { bg: '#f97316', icon: IC.doc }
    };
    var EMOJIS = ['😀', '😊', '👍', '🙏', '👋', '✅', '🙌', '😉', '🤝', '📞', '📄', '🔧', '🔥', '💧', '⏰', '🙂'];
    var TASK_STATUS = [['open', 'Abierto'], ['pending', 'Pendiente'], ['in_progress', 'En Proceso']];
    var TASK_TYPES =[['llamada', 'Llamada'], ['whatsapp', 'WhatsApp'], ['correo', 'Correo'], ['visita', 'Visita'], ['cobranza', 'Cobranza']];
    function svg(d, size, stroke, w, extra) {
        return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="' + (stroke || 'currentColor') + '" stroke-width="' + (w || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' + (extra || '') + '><path d="' + d + '"></path></svg>';
    }

    // ── estado ──────────────────────────────────────────────────────────
    var THEME_KEY = 'lw-theme';
    var dark = false;
    try { dark = window.localStorage.getItem(THEME_KEY) === 'dark'; } catch (e) { dark = false; }
    var S = {
        f: { source: D.filters && D.filters.source || '', chip: D.filters && D.filters.chip || '', q: D.filters && D.filters.q || '', tag: D.filters && D.filters.tag || '' },
        sel: D.selected ? D.selected.id : null,
        reset: function () {
            this.ctab = 'whatsapp'; this.waMode = ''; this.waText = ''; this.notaText = ''; this.noteDraft = ''; this.tagDraft = '';
            this.emojiOpen = false; this.editOpen = false; this.ce = null; this.nd = { name: '', amount: '', currency: 'MXN' };
            this.newDealOpen = null; this.tpl = ''; this.tplParams = []; this.waFile = null; this.waThumb = ''; this.waQuote = null; this.attMenu = '';
        },
        modal: '', mf: null, tk: null, cu: null, custErr: '', tpls: null, tplsFor: null, busy: false, fp: null
    };
    S.reset();

    // ── barra de estado / avisos ────────────────────────────────────────
    var TONE = { ok: 'ok', warn: 'warn', bad: 'bad', note: 'info', info: 'info' };
    function hint() {
        var c = D.counts || {};
        return inboxTitle + ' · ' + (c.open || 0) + ' conversaciones abiertas · ' + ((D.kpis || {}).sin_atender || 0) + ' sin atender · se actualiza en vivo cada 5 s';
    }
    function say(tone, text, undo) {
        var hasBar = !!root.querySelector('[data-sap-statusbar]');
        if (hasBar && SAP.status) {
            SAP.status(text, TONE[tone] || 'info', undo ? { actions: [{ label: 'Deshacer', onClick: undo }] } : {});
        } else if (SAP.toast && tone !== 'note') {
            SAP.toast(text, { tone: TONE[tone] || 'info', action: undo ? { label: 'Deshacer', onClick: undo } : null });
        }
    }
    // Aviso para complementos (leads-inbox-audience.js): la lista, las filas o la ficha se volvieron a pintar.
    function emit(part) {
        try { root.dispatchEvent(new CustomEvent('lvi:rendered', { detail: { part: part } })); } catch (e) { /* nada */ }
    }
    function errText(res) {
        var d = res && res.data || {};
        if (res && res.status === 403) return 'No tienes permiso para esta acción.';
        if (res && res.status === 419) return 'La sesión expiró: recarga la página.';
        if (res && res.status === 429) return 'Demasiados envíos seguidos: espera un minuto.';
        if (d.errors) { var k = Object.keys(d.errors)[0]; if (k) return [].concat(d.errors[k])[0]; }
        return d.message || 'No se pudo completar la acción.';
    }

    // ── servidor ────────────────────────────────────────────────────────
    function query(extra) {
        var p = new URLSearchParams();
        ['source', 'chip', 'q', 'tag'].forEach(function (k) { if (S.f[k]) p.set(k, S.f[k]); });
        if (extra && extra.lead) p.set('lead', extra.lead);
        return p;
    }
    function syncUrl() {
        var p = query(S.sel ? { lead: S.sel } : null);
        if (C.embed) p.set('embed', '1');
        var qs = p.toString();
        try { window.history.replaceState(null, '', U.self + (qs ? '?' + qs : '')); } catch (e) { /* nada */ }
        var uq = root.querySelector('[data-lvi-urlq]');
        if (uq) uq.textContent = '?inbox=' + C.box + (S.sel ? '&lead=' + S.sel : '') + (S.f.source ? '&source=' + S.f.source : '') + (S.f.chip ? '&chip=' + S.f.chip : '');
    }
    var loadSeq = 0;
    function load(opts) {
        opts = opts || {};
        var seq = ++loadSeq;
        var p = query(opts.lead ? { lead: opts.lead } : null);
        return SAP.fetchJson(U.data + '?' + p.toString()).then(function (res) {
            if (seq !== loadSeq) return;
            if (!res.ok) { say('bad', errText(res)); return; }
            var prevSel = S.sel;
            D = res.data;
            S.sel = D.selected ? D.selected.id : null;
            if (prevSel !== S.sel && !opts.keepDrafts) S.reset();
            render(opts.silent);
            syncUrl();
        });
    }
    function post(url, body, opts) {
        opts = opts || {};
        if (!url) return Promise.resolve(null);
        S.busy = true;
        return SAP.fetchJson(url, { method: opts.method || 'POST', body: body || {} }).then(function (res) {
            S.busy = false;
            if (res.ok && res.data && res.data.redirect && opts.follow !== false) { window.location.href = res.data.redirect; return res; }
            if (!res.ok) say('bad', errText(res));
            return res;
        }, function () { S.busy = false; say('bad', 'Sin conexión con el servidor.'); return null; });
    }
    function act(name, body, okMsg, undo) {
        var sel = D.selected;
        if (!sel) return Promise.resolve(null);
        return post(idUrl((U.act || {})[name], sel.id), body).then(function (res) {
            if (res && res.ok) {
                say('ok', okMsg || (res.data && res.data.message) || 'Listo.', undo);
                return load({ lead: sel.id, keepDrafts: true }).then(function () { return res; });
            }
            return res;
        });
    }

    // ── render ──────────────────────────────────────────────────────────
    function render(silent) {
        root.classList.toggle('lw-dark', dark);
        renderBar();
        renderHead();
        renderListTop(silent);
        renderRows();
        var ae = document.activeElement;
        var typingConv = ae && root.querySelector('[data-lvi-conv]').contains(ae) && /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName);
        var typingInfo = ae && root.querySelector('[data-lvi-info]').contains(ae) && /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName);
        if (silent && typingConv) renderThread(); else renderConv();
        if (!(silent && typingInfo)) renderInfo();
        if (!silent) renderModal();
        if (SAP.statusHint) SAP.statusHint(hint());
        positions();
        dirty();
    }

    function renderBar() {
        var sel = D.selected;
        $$('[data-lvi-act]').forEach(function (b) {
            var id = b.getAttribute('data-lvi-act');
            var tip = b.querySelector('[data-lvi-tip]');
            if (id === 'full') { b.disabled = !sel; if (tip) tip.textContent = sel ? 'Ficha completa de ' + sel.name : 'Selecciona un lead'; }
            if (id === 'dark') { b.classList.toggle('on', dark); b.setAttribute('aria-pressed', dark ? 'true' : 'false'); }
        });
    }

    function renderHead() {
        var nav = $('[data-lvi-inboxes]');
        var counts = (D.counts || {}).inboxes || {};
        var kpis = D.kpis || {};
        nav.innerHTML = [['entrada', 'Entrada'], ['correo', 'Correo']].map(function (x) {
            var on = x[0] === C.box;
            var n = on ? (kpis.sin_atender || 0) : (counts[x[0]] || 0);
            return '<a href="' + esc((U.inboxes || {})[x[0]] || '#') + '" aria-current="' + (on ? 'page' : 'false') + '" style="display: inline-flex; align-items: center; gap: 6px; height: 30px; padding: 0 12px; border-radius: 6px; font-size: 13px; font-weight: 700; color: ' + (on ? '#ffffff' : '#374151') + '; background: ' + (on ? '#f97316' : 'transparent') + '; text-decoration: none;"' + (on ? '' : ' data-sap-nav') + '>' + x[1]
                + '<span title="Sin atender" style="min-width: 18px; height: 18px; padding: 0 5px; box-sizing: border-box; border-radius: 9px; background: ' + (on ? '#ffffff' : '#c81e1e') + '; color: ' + (on ? '#c4480a' : '#ffffff') + '; font-size: 11px; line-height: 18px; text-align: center;">' + n + '</span></a>';
        }).join('');
        var sin = kpis.sin_atender || 0;
        $('[data-lvi-kpis]').innerHTML =
            '<span><strong style="font-size: 15px; font-weight: 800; color: ' + (sin ? '#c2410c' : '#17191c') + ';">' + sin + '</strong> sin atender</span>'
            + '<span><strong class="d-ink" style="font-size: 15px; font-weight: 800; color: #17191c;" title="Promedio de los últimos 30 días entre la llegada del lead y el primer contacto">' + esc(dash(kpis.primera)) + '</strong> 1.ª respuesta</span>';
    }

    function renderListTop(silent) {
        var top = $('[data-lvi-list-top]');
        var ae = document.activeElement;
        if (silent && top.contains(ae)) return;
        var c = D.counts || {};
        var tiles = c.tiles || {};
        var chips = c.chips || {};
        var h = '';
        if (!isCorreo) {
            h += '<div style="display: flex; flex-shrink: 0; gap: 4px; padding: 12px 12px 10px;">';
            [['', 'Todos', IC.all, 'todos'], ['whatsapp', 'WhatsApp', IC.wa, 'whatsapp'], ['llamada', 'Llamadas', IC.tel, 'llamada'], ['formulario', 'Formulario', IC.form, 'formulario']].forEach(function (t) {
                var on = S.f.source === t[0];
                var n = tiles[t[3]] || 0;
                h += '<button type="button" class="lw-tile ' + (on ? 'is-on' : '') + ' d-surf" data-a="tile" data-v="' + t[0] + '" title="' + t[1] + '" aria-label="' + t[1] + ': ' + n + '" aria-pressed="' + on + '" style="flex: 1 0 auto; display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 34px; padding: 0 10px; border: 1px solid ' + (on ? '#f97316' : '#e6e8eb') + '; border-radius: 8px; background: ' + (on ? '#fff4ec' : '#ffffff') + '; color: ' + (on ? '#c2410c' : '#374151') + '; font: 700 12.5px Inter, sans-serif; cursor: pointer; white-space: nowrap;">'
                    + svg(t[2], 14, null, 1.8) + '<span>' + n + '</span></button>';
            });
            h += '</div>';
        } else {
            h += '<div style="height: 12px; flex-shrink: 0;"></div>';
        }
        h += '<form role="search" data-lvi-search style="position: relative; flex-shrink: 0; padding: 0 12px 10px; margin: 0;">'
            + '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2" stroke-linecap="round" aria-hidden="true" style="position: absolute; left: 24px; top: 11px; pointer-events: none;"><circle cx="11" cy="11" r="7"></circle><path d="M21 21l-4.3-4.3"></path></svg>'
            + '<input class="lw-f d-field" type="search" name="q" value="' + esc(S.f.q) + '" aria-label="Buscar nombre, teléfono o correo" placeholder="Buscar nombre, teléfono o correo" style="width: 100%; box-sizing: border-box; height: 38px; border: 1px solid #d4d7dc; border-radius: 9px; font: 400 13.5px Inter, sans-serif; padding: 0 12px 0 34px; background: #ffffff; color: #17191c;"></form>';
        h += '<div class="d-line" style="display: flex; flex-shrink: 0; flex-wrap: wrap; gap: 6px; padding: 0 12px 12px; border-bottom: 1px solid #eef0f2;">';
        var chipDef = [['', 'Todos', '', 'todos'], ['sin_atender', 'Sin atender', '', 'sin_atender'], ['mios', 'Míos', '', 'mios'], ['sin_asignar', 'Sin asignar', '', 'sin_asignar']];
        if (c.closable) chipDef.push(['cerradas', 'Cerradas', 'Conversaciones cerradas: vuelven a la bandeja cuando el cliente escribe', 'cerradas']);
        chipDef.forEach(function (x) {
            var on = S.f.chip === x[0];
            h += '<button type="button" class="lw-chip ' + (on ? 'is-on' : 'd-chip') + '" data-a="chip" data-v="' + x[0] + '" title="' + esc(x[2]) + '" aria-pressed="' + on + '" style="display: inline-flex; align-items: center; gap: 5px; height: 28px; padding: 0 10px; border: 0; border-radius: 14px; background: ' + (on ? '#17191c' : '#f0f1f3') + '; color: ' + (on ? '#ffffff' : '#4b5563') + '; font: 700 12px Inter, sans-serif; cursor: pointer;">' + x[1] + ' <b style="opacity: .7; font-weight: 700;">' + (chips[x[3]] || 0) + '</b></button>';
        });
        var opts = D.tagOptions || [];
        if (opts.length || S.f.tag) {
            var tOn = !!S.f.tag;
            h += '<select data-f4-select class="lw-chip d-chip" data-a="tagFilter" aria-label="Filtrar por etiqueta" style="height: 28px; max-width: 170px; padding: 0 10px; border: 0; border-radius: 14px; background: ' + (tOn ? '#17191c' : '#f0f1f3') + '; color: ' + (tOn ? '#ffffff' : '#4b5563') + '; font: 700 12px Inter, sans-serif; cursor: pointer;"><option value="">Etiqueta: todas</option>'
                + opts.map(function (o) { return '<option value="' + o.id + '"' + (String(o.id) === String(S.f.tag) ? ' selected' : '') + '>' + esc(o.name) + '</option>'; }).join('') + '</select>';
        }
        h += '</div>';
        top.innerHTML = h;
        emit('listTop');
    }

    function chIcons(ch, size) {
        return [[IC.wa, ch.wa], [IC.tel, ch.tel], [IC.mail, ch.mail]].map(function (x) {
            return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="' + (x[1] ? '#6b7280' : '#9ca3af') + '" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="opacity: ' + (x[1] ? '1' : '.45') + ';"><path d="' + x[0] + '"></path></svg>';
        }).join('') + (ch.wa && ch.tel && ch.mail ? '<span style="font-size: 9.5px; font-weight: 800; color: #6b7280; margin-left: 2px;">3/3</span>' : '');
    }
    function tagPill(t, h) {
        var c = tagColors(t.color);
        return '<span style="display: inline-flex; align-items: center; height: ' + (h || 18) + 'px; padding: 0 7px; border-radius: 999px; background: ' + c.bg + '; color: ' + c.fg + '; font-size: 10.5px; font-weight: 700; white-space: nowrap;">' + esc(t.name) + '</span>';
    }

    /** Marca de un dato que viene del cliente ligado y no del lead. */
    function custMark(title) {
        return '<span title="' + esc(title) + '" style="font-size: 10.5px; font-weight: 700; color: #6b7280; white-space: nowrap;">del cliente</span>';
    }

    function renderRows() {
        var nav = $('[data-lvi-rows]');
        var rows = D.rows || [];
        if (!rows.length) {
            nav.innerHTML = '<div style="padding: 40px 20px; text-align: center;"><b class="d-ink" style="display: block; font-size: 14px; color: #17191c; margin-bottom: 4px;">No hay leads con estos filtros</b><span class="d-mut" style="font-size: 12.5px; color: #6b7280;">Ajusta la búsqueda o el canal para ver más conversaciones.</span></div>';
            emit('rows');
            return;
        }
        nav.innerHTML = rows.map(function (r) {
            var on = r.id === S.sel;
            var s = SRC[r.source] || SRC.manual;
            return '<button type="button" class="lw-row ' + (on ? 'is-on' : '') + ' d-line ' + (on ? 'd-act' : '') + '" data-a="pick" data-v="' + r.id + '" aria-current="' + on + '" style="position: relative; width: 100%; display: flex; gap: 11px; padding: 12px 14px 12px 11px; border: 0; border-bottom: 1px solid #eef0f2; border-left: 3px solid ' + (on ? '#f97316' : 'transparent') + '; background: ' + (on ? '#fff4ec' : 'transparent') + '; text-align: left; font-family: inherit; color: #17191c; cursor: pointer; box-sizing: border-box;">'
                + '<span style="position: relative; flex-shrink: 0; width: 44px; height: 44px;">'
                + '<span style="width: 44px; height: 44px; border-radius: 50%; background: #ffedd5; color: #c2410c; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800;">' + esc(initials(r.name)) + '</span>'
                + '<span title="' + esc(r.srcLabel) + '" style="position: absolute; right: -2px; bottom: -2px; width: 18px; height: 18px; box-sizing: border-box; border-radius: 50%; background: ' + s.bg + '; color: #ffffff; border: 2px solid ' + (on ? '#fff4ec' : '#ffffff') + '; display: flex; align-items: center; justify-content: center;">' + svg(s.icon, 9, null, 3) + '</span></span>'
                + '<span style="flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px;">'
                + '<span style="display: flex; align-items: baseline; gap: 8px;"><span class="d-ink" style="flex: 1; min-width: 0; font-size: 14px; font-weight: ' + (r.unread ? '800' : '700') + '; color: #17191c; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' + esc(r.name) + '</span>'
                + '<span style="display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px; color: #9ca3af; font-weight: 600; white-space: nowrap; flex-shrink: 0;">' + (r.hot ? '<span aria-label="Respondió" style="width: 7px; height: 7px; border-radius: 50%; background: #f97316;"></span>' : '') + esc(r.time) + '</span></span>'
                + '<span style="display: flex; align-items: center; gap: 8px; min-width: 0;"><span class="' + (r.unread ? 'd-ink' : 'd-mut') + '" style="flex: 1; min-width: 0; font-size: 13px; color: ' + (r.unread ? '#17191c' : '#6b7280') + '; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' + esc(r.prev) + '</span>'
                + (r.unread ? '<span title="Sin atender" aria-label="Sin atender" style="width: 10px; height: 10px; border-radius: 50%; background: #22a755; flex-shrink: 0;"></span>' : '') + '</span>'
                + (r.tags && r.tags.length ? '<span style="display: flex; gap: 4px; margin-top: 3px; overflow: hidden; flex-wrap: nowrap;">' + r.tags.slice(0, 3).map(function (t) { return tagPill(t); }).join('') + '</span>' : '')
                + '<span style="display: flex; align-items: center; gap: 6px; margin-top: 2px;">'
                + (r.hot ? '<span style="font-size: 11px; font-weight: 700; color: #c2410c; background: #ffedd5; padding: 2px 7px; border-radius: 5px; white-space: nowrap;">Respondió' + (r.hotAgo ? ' · ' + esc(r.hotAgo) : '') + '</span>' : '')
                + (r.closed ? '<span title="Conversación cerrada el ' + esc(r.closed) + '" class="d-chip" style="display: inline-flex; align-items: center; height: 20px; padding: 0 7px; border-radius: 5px; font-size: 11px; font-weight: 700; background: #f0f1f3; color: #64748b; white-space: nowrap;">Cerrada</span>' : '')
                + '<span style="font-size: 11px; font-weight: 700; color: #9a3412; background: #fff1e6; padding: 2px 7px; border-radius: 5px; white-space: nowrap; max-width: 55%; overflow: hidden; text-overflow: ellipsis;">' + esc(r.stage) + '</span>'
                + '<span title="' + esc(r.ch.label) + '" aria-label="' + esc(r.ch.label) + '" style="display: inline-flex; align-items: center; gap: 2px;">' + chIcons(r.ch, 11) + '</span>'
                + '<span title="' + esc(r.whoName) + '" class="d-chip" style="margin-left: auto; width: 20px; height: 20px; border-radius: 50%; background: #f0f1f3; color: #4b5563; font-size: 9.5px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">' + esc(r.who) + '</span>'
                + '</span></span></button>';
        }).join('');
        emit('rows');
    }

    // ── panel central ───────────────────────────────────────────────────
    var BTN = 'height: 36px; padding: 0 12px; border-radius: 9px; display: inline-flex; align-items: center; gap: 6px; font: 700 13px Inter, sans-serif; background: #ffffff; color: #17191c; border: 1px solid #e6e8eb; cursor: pointer; text-decoration: none;';
    function renderConv() {
        var box = $('[data-lvi-conv]');
        var L = D.selected;
        if (!L) {
            box.innerHTML = '<div style="margin: auto; padding: 24px; text-align: center;"><b class="d-ink" style="display: block; font-size: 15px; color: #17191c; margin-bottom: 4px;">Selecciona un lead</b><span class="d-mut" style="font-size: 13px; color: #6b7280;">Elige una conversación de la lista para ver su historial y responder.</span></div>';
            return;
        }
        var wa = L.wa || {};
        var h = '<div class="d-surf d-line" style="flex-shrink: 0; display: flex; align-items: center; gap: 12px; padding: 10px 16px; background: #ffffff; border-bottom: 1px solid #eef0f2; flex-wrap: wrap;">'
            + '<span style="width: 42px; height: 42px; border-radius: 50%; background: #ffedd5; color: #c2410c; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; flex-shrink: 0;">' + esc(initials(L.name)) + '</span>'
            + '<div style="min-width: 200px; flex: 1 1 200px; display: flex; flex-direction: column; gap: 3px;"><div style="display: flex; align-items: center; gap: 8px; min-width: 0;">'
            + '<h2 class="d-ink" style="margin: 0; font-size: 16px; font-weight: 800; color: #17191c; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 4em; flex: 0 1 auto;">' + esc(L.name) + '</h2>'
            + '<p class="d-mut" style="margin: 0; font-size: 12.5px; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; flex: 0 3 auto;" title="' + esc(L.subtitle) + '">' + esc(L.subtitle) + '</p>'
            + '<span title="' + esc(L.ch.label) + '" style="display: inline-flex; align-items: center; gap: 2px; flex-shrink: 0;">' + chIcons(L.ch, 12) + '</span>'
            + (wa.channel ? '<span title="Canal de WhatsApp de esta conversación: ' + esc(wa.channelLabel || '') + '" style="display: inline-flex; align-items: center; padding: 1px 7px; border-radius: 999px; font-size: 10.5px; font-weight: 800; letter-spacing: .04em; line-height: 1.5; background: ' + (wa.channel === 'qr' ? '#dcfce7' : '#e0f2fe') + '; color: ' + (wa.channel === 'qr' ? '#15803d' : '#0369a1') + '; flex-shrink: 0;">' + (wa.channel === 'qr' ? 'QR' : 'API') + '</span>' : '')
            + '</div>';
        if (wa.ready) {
            var ws;
            if (!wa.windowRequired) ws = { t: (wa.channelLabel || 'WhatsApp QR') + ' · texto libre, sin ventana de 24 h', fg: '#15803d', bg: 'transparent', pad: '0', bar: false };
            else if (wa.windowOpen) ws = { t: 'Ventana de 24 h abierta · ' + Math.floor(wa.winMin / 60) + ' h ' + String(wa.winMin % 60).padStart(2, '0') + ' min restantes', fg: '#15803d', bg: 'transparent', pad: '0', bar: true, pct: Math.max(0, Math.min(100, Math.round(wa.winMin / 1440 * 100))) + '%' };
            else ws = { t: 'Ventana de 24 h cerrada · solo plantillas', fg: '#a16207', bg: '#fef3c7', pad: '2px 10px', bar: false };
            h += '<div style="display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; line-height: 1.4; color: ' + ws.fg + '; background: ' + ws.bg + '; padding: ' + ws.pad + '; border-radius: 999px; align-self: flex-start;"><span style="width: 7px; height: 7px; border-radius: 50%; background: currentColor; flex-shrink: 0;"></span><span>' + esc(ws.t) + '</span>'
                + (ws.bar ? '<span aria-hidden="true" style="width: 80px; height: 4px; border-radius: 2px; background: #e6e8eb; overflow: hidden;"><span style="display: block; height: 100%; width: ' + ws.pct + '; background: #22a755;"></span></span>' : '') + '</div>';
        }
        h += '</div><div style="margin-left: auto; display: flex; gap: 6px; align-items: center; flex-shrink: 0;">';
        if (L.tel) h += '<a class="lw-btn d-surf d-ink" href="tel:' + esc(L.tel) + '" title="Llamar" style="' + BTN + '">' + svg(IC.tel, 15, '#2563eb') + 'Llamar</a>';
        if (L.ch.wa && (wa.ready || L.waDigits)) h += '<button type="button" class="lw-btn d-surf d-ink" data-a="doWa" title="WhatsApp" style="' + BTN + '">' + svg(IC.wa, 15, '#22a755') + 'WhatsApp</button>';
        if (L.email) h += '<button type="button" class="lw-btn d-surf d-ink" data-a="openMail" title="Correo" style="' + BTN + '">' + svg(IC.mail, 15, '#64748b') + 'Correo</button>';
        if (L.closable && CAN.edit) {
            if (!L.closed) h += '<button type="button" class="lw-btn d-surf d-ink" data-a="askClose" title="Cerrar conversación: sale de la bandeja hasta que el cliente vuelva a escribir" style="' + BTN + '">' + svg(IC.ok, 15, '#64748b') + 'Cerrar conversación</button>';
            else h += '<button type="button" class="lw-btn d-surf d-ink" data-a="reopen" title="Reabrir conversación: vuelve a la bandeja" style="' + BTN + '">' + svg(IC.reopen, 15, '#1f9d55') + 'Reabrir</button>';
        }
        h += '</div></div>';
        if (L.closed) {
            h += '<div role="status" class="d-chip" style="flex-shrink: 0; display: flex; align-items: center; gap: 8px; margin: 8px 16px 0; padding: 8px 12px; border-radius: 9px; background: #f0f1f3; color: #6b7280; font-size: 12.5px;"><span><b class="d-ink" style="color: #17191c;">Conversación cerrada</b> el ' + esc(L.closedAt) + '. No aparece en la bandeja; vuelve sola cuando el cliente escriba de nuevo.</span></div>';
        }
        // Etapas (chevrons del Embudo de Venta) + Perdido + Tomar lead
        var open = (L.stages || []).filter(function (s) { return !s.lost; });
        var lost = (L.stages || []).filter(function (s) { return s.lost; })[0];
        var curIdx = -1;
        open.forEach(function (s, i) { if (s.id === L.stageId) curIdx = i; });
        var isLost = lost && lost.id === L.stageId;
        h += '<div class="d-surf d-line" style="flex-shrink: 0; display: flex; align-items: center; gap: 8px; padding: 8px 16px; background: #ffffff; border-bottom: 1px solid #eef0f2;">'
            + '<ol style="list-style: none; margin: 0; padding: 0; display: flex; gap: 2px; flex: 1; min-width: 0;">';
        if (!open.length) h += '<li style="flex: 1; min-width: 0; font-size: 12px; color: #6b7280;">—</li>';
        open.forEach(function (s, i) {
            var clip = i === 0 ? 'polygon(0 0, calc(100% - 9px) 0, 100% 50%, calc(100% - 9px) 100%, 0 100%)' : 'polygon(0 0, calc(100% - 9px) 0, 100% 50%, calc(100% - 9px) 100%, 0 100%, 9px 50%)';
            var before = !isLost && curIdx >= 0 && i < curIdx;
            h += '<li style="flex: 1; min-width: 0;">';
            if (s.id === L.stageId) h += '<span aria-current="step" style="display: block; height: 26px; line-height: 26px; padding: 0 12px; background: #f97316; color: #ffffff; font-size: 11.5px; font-weight: 700; text-align: center; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; clip-path: ' + clip + ';">' + esc(s.name) + '</span>';
            else h += '<button type="button" class="lw-chev ' + (before ? '' : 'd-chip') + '" data-a="stage" data-v="' + s.id + '"' + (CAN.edit ? '' : ' disabled') + ' style="display: block; width: 100%; height: 26px; line-height: 26px; padding: 0 12px; border: 0; background: ' + (before ? '#fed7aa' : '#f0f1f3') + '; color: ' + (before ? '#9a3412' : '#4b5563') + '; font: 700 11.5px Inter, sans-serif; text-align: center; cursor: pointer; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; clip-path: ' + clip + ';">' + esc(s.name) + '</button>';
            h += '</li>';
        });
        h += '</ol>';
        if (lost) {
            h += '<button type="button" data-a="stage" data-v="' + lost.id + '"' + (isLost || !CAN.edit ? ' disabled' : '') + ' style="height: 26px; padding: 0 12px; border: 1px solid ' + (isLost ? '#f5c2c2' : '#e6e8eb') + '; border-radius: 6px; background: ' + (isLost ? '#fde8e8' : '#ffffff') + '; color: ' + (isLost ? '#b91c1c' : '#6b7280') + '; font: 700 11.5px Inter, sans-serif; cursor: pointer; white-space: nowrap;">' + esc(lost.name) + '</button>';
        }
        if (!L.assignee && CAN.edit) h += '<button type="button" data-a="take" style="height: 30px; padding: 0 12px; border: 1px solid #ff6213; border-radius: 8px; background: #ff6213; color: #ffffff; font: 700 12.5px Inter, sans-serif; cursor: pointer; white-space: nowrap;">Tomar lead</button>';
        h += '</div>';
        h += '<div class="d-thread" data-lvi-thread style="flex: 1; min-height: 0; overflow-y: auto; padding: 18px 20px 12px; display: flex; flex-direction: column; gap: 4px; background-color: #f6f2ec; background-image: radial-gradient(rgba(120, 90, 60, .08) 1px, transparent 1px); background-size: 18px 18px;"></div>';
        h += '<div class="d-surf d-line" data-lvi-composer style="flex-shrink: 0; position: relative; background: #ffffff; border-top: 1px solid #eef0f2; padding: 8px 16px 12px;"></div>';
        box.innerHTML = h;
        renderThread(true);
        renderComposer();
    }

    function bubble(e) {
        var out = e.out, isNote = e.ch === 'nota', isMail = e.ch === 'correo';
        var bg = isNote ? '#fef3c7' : (out ? '#ffe8d6' : '#ffffff');
        var br = isNote ? '10px' : (out ? '14px 4px 14px 14px' : '4px 14px 14px 14px');
        var h = '<div style="display: flex; justify-content: ' + (out ? 'flex-end' : 'flex-start') + '; margin-top: ' + (isNote ? '8px' : '4px') + ';">'
            + '<div class="' + (isNote ? 'd-note' : (out ? 'd-bout' : 'd-bin')) + '" style="width: fit-content; max-width: min(70%, 560px); background: ' + bg + '; border: ' + (isNote ? '1px dashed #f59e0b' : '0') + '; border-radius: ' + br + '; padding: ' + (isNote ? '7px 12px 5px' : '7px 10px 5px 12px') + '; font-size: ' + (isNote ? '14px' : '14.5px') + '; line-height: 1.4; box-shadow: 0 1px 1px rgba(0,0,0,.07); display: flex; flex-direction: column; gap: 2px; color: #17191c;">';
        if (isMail && e.title) h += '<div style="display: flex; gap: 5px; align-items: center; font-size: 12px; font-weight: 800; color: #374151;">' + svg(IC.mail, 12, null, 1.8) + '<b class="d-ink" style="color: #17191c; font-weight: 800;">' + esc(e.title) + '</b></div>';
        if (isNote) h += '<div style="font-size: 11px; font-weight: 800; color: #a16207;">' + esc(e.title) + '</div>';
        if (e.media && e.media.url) {
            var m = e.media;
            if (m.kind === 'image') h += '<a class="lw-media" href="' + esc(m.url) + '" target="_blank" rel="noopener noreferrer" title="Ver imagen completa"><img src="' + esc(m.url) + '" alt="Imagen recibida por WhatsApp" loading="lazy"></a>';
            else if (m.kind === 'audio') h += '<span class="lw-media"><audio controls preload="none" src="' + esc(m.url) + '"></audio></span>';
            else if (m.kind === 'video') h += '<span class="lw-media"><video controls preload="metadata" src="' + esc(m.url) + '"></video></span>';
            else h += '<a href="' + esc(m.url) + '" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid #e5e7eb; border-radius: 8px; background: #ffffff; font-size: 12.5px; font-weight: 600; color: #c2410c; text-decoration: none;">' + svg(IC.doc, 14) + esc(m.name || 'Documento') + '</a>';
        }
        if (e.body) h += '<div class="d-txt lw-msgb" style="white-space: pre-wrap; word-break: break-word; color: inherit;">' + (e.ch === 'whatsapp' ? linkify(e.body) : esc(e.body)) + '</div>';
        if (e.hidden) h += '<details class="lw-more" style="margin-top: 8px; border-top: 1px dashed rgba(0,0,0,.14); padding-top: 6px;"><summary>Ver historial y texto completo del correo</summary><div style="margin-top: 6px; font-size: 12px; color: #6b7280; white-space: pre-wrap; max-height: 240px; overflow: auto;">' + esc(e.hidden) + '</div></details>';
        if (e.files && e.files.length) {
            h += '<div style="display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0 2px;">' + e.files.map(function (f) {
                var inner = svg(IC.clip, 13) + esc(f.n) + ' <small style="color: #6b7280;">' + esc(f.s) + '</small>';
                var st = 'display: inline-flex; align-items: center; gap: 6px; padding: 5px 9px; border: 1px solid #e5e7eb; border-radius: 8px; background: #ffffff; color: #111827; font: 400 12px Inter, sans-serif; cursor: pointer;';
                return f.url ? '<a class="lw-file" href="' + esc(f.url) + '" target="_blank" rel="noopener" title="Abrir ' + esc(f.n) + '" style="' + st + '">' + inner + '</a>'
                    : '<span title="Demasiado grande para descargarse" style="' + st + ' opacity: .6; cursor: default;">' + inner + '</span>';
            }).join('') + '</div>';
        }
        if (e.acts && e.acts.length) {
            h += '<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 8px; padding-top: 8px; border-top: 1px solid rgba(0,0,0,.08);">' + e.acts.map(function (a) {
                var st = 'display: inline-flex; align-items: center; min-height: 30px; padding: 4px 11px; border: 1px solid #d6dae0; border-radius: 8px; background: #ffffff; color: #1f2937; font: 600 12px Inter, sans-serif; cursor: pointer;';
                if (a.post) return '<button type="button" class="lwa-btn" data-a="mailDeal" data-url="' + esc(a.post) + '" data-email="' + esc(a.email_id || '') + '" title="' + esc(a.tip) + '" style="' + st + '">' + esc(a.t) + '</button>';
                return '<a class="lwa-btn" href="' + esc(a.href || '#') + '" title="' + esc(a.tip) + '" style="' + st + '" data-sap-nav>' + esc(a.t) + '</a>';
            }).join('') + '</div>';
        }
        if (e.by) h += '<div style="display: flex; margin-top: 8px; padding-top: 8px; border-top: 1px solid rgba(0,0,0,.08);"><span style="font-size: 12px; color: #6b7280;">' + esc(e.by) + '</span></div>';
        var tick = out && e.ch === 'whatsapp';
        h += '<div style="align-self: flex-end; display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; color: ' + (out ? '#78716c' : (isNote ? '#a16207' : '#9ca3af')) + ';"><span>' + esc(e.at) + '</span>'
            + (tick ? '<svg width="16" height="11" viewBox="0 0 16 11" fill="none" stroke="' + (e.ack === 'read' ? '#2b9bd8' : '#9ca3af') + '" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + (e.ack === 'sent' ? 'M1 5.8l2.6 2.6L9.5 2.5' : 'M1 5.8l2.6 2.6L9.5 2.5M6.5 8.4L12.4 2.5') + '"></path></svg>' : '')
            + '</div></div></div>';
        return h;
    }
    function threadHtml(items) {
        return items.map(function (e) {
            if (e.k === 'day') return '<div style="display: flex; justify-content: center; margin: 10px 0 6px;"><span class="d-day" style="font-size: 11.5px; font-weight: 700; color: #6b7280; background: #ffffff; padding: 4px 12px; border-radius: 8px; box-shadow: 0 1px 1px rgba(0,0,0,.06);">' + esc(e.t) + '</span></div>';
            if (e.k === 'ev') return '<div style="display: flex; justify-content: center; margin: 6px 0;"><span class="d-day" style="background: rgba(255,255,255,.7); color: #6b7280; font-size: 11.5px; padding: 3px 10px; border-radius: 8px;">' + esc(e.t) + '<em style="font-style: normal; color: #9ca3af; margin-left: 6px;">' + esc(e.at) + '</em></span></div>';
            if (e.k === 'more') return '<div style="display: flex; justify-content: center; margin: 6px 0;"><button type="button" data-a="more" class="d-day" style="border: 0; background: rgba(255,255,255,.7); color: #c2410c; font: 700 11.5px Inter, sans-serif; padding: 3px 10px; border-radius: 8px; cursor: pointer;">' + esc(e.t) + '</button></div>';
            return bubble(e);
        }).join('');
    }
    function renderThread(force) {
        var th = $('[data-lvi-thread]');
        var L = D.selected;
        if (!th || !L) return;
        var atBottom = force || th.scrollHeight - th.scrollTop - th.clientHeight < 40;
        var items = L.thread || [];
        th.innerHTML = items.length ? threadHtml(items) : '<p class="d-mut" style="margin: auto; font-size: 13px; color: #6b7280;">Aún no hay actividad en este lead.</p>';
        if (atBottom) th.scrollTop = th.scrollHeight;
    }

    function quickRowHtml() {
        var L = D.selected;
        var q = S.waText.indexOf('/') === 0 ? S.waText.slice(1).trim() : '';
        var all = L.quick || [];
        var list = q ? all.filter(function (k) { return strip(k.l).indexOf(strip(q)) >= 0; }) : all;
        return '<div aria-label="Respuestas rápidas" data-lvi-quick style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 8px; align-items: center; outline: ' + (q !== '' || S.waText === '/' ? '2px solid #ffedd5' : 'none') + '; outline-offset: 3px; border-radius: 14px;">'
            + list.map(function (k, i) { return '<button type="button" class="lw-quick-b" data-a="quick" data-v="' + all.indexOf(k) + '" title="' + esc(k.text) + '" style="flex-shrink: 0; height: 28px; padding: 0 11px; border: 1px solid #fed7aa; border-radius: 14px; background: #fff7ed; color: #9a3412; font: 700 12px Inter, sans-serif; cursor: pointer; white-space: nowrap;">' + esc(k.l) + '</button>'; }).join('')
            + (U.replies ? '<a href="' + esc(U.replies) + '" title="Configurar respuestas rápidas" aria-label="Configurar respuestas rápidas" data-sap-nav style="width: 28px; height: 28px; border: 0; border-radius: 14px; background: transparent; color: #6b7280; display: inline-flex; align-items: center; justify-content: center; cursor: pointer;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + IC.gear1 + '"></path><path d="' + IC.gear2 + '"></path></svg></a>' : '')
            + (q && !list.length ? '<span style="font-size: 12px; color: #6b7280;">Ninguna respuesta coincide con «' + esc(q) + '».</span>' : '')
            + '</div>';
    }
    var SEND_BTN = 'width: 46px; height: 46px; border: 0; border-radius: 50%; color: #ffffff; cursor: pointer; display: flex; align-items: center; justify-content: center; flex-shrink: 0; padding: 0; box-shadow: 0 2px 6px rgba(0,0,0,.12);';
    var SEND_SVG = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + IC.send1 + '"></path><path d="' + IC.send2 + '"></path></svg>';

    // Menú del clip: archivo del equipo o cotización del cliente en PDF (con el negocio al que está ligada).
    function attMenuHtml(quotes) {
        var item = 'display: block; width: 100%; text-align: left; border: 0; border-radius: 8px; background: transparent; padding: 8px 10px; font: 600 13px Inter, sans-serif; color: #17191c; cursor: pointer;';
        var h = '<div data-lvi-attmenu class="d-surf d-line" style="position: absolute; left: 0; bottom: 100%; margin-bottom: 6px; width: 340px; max-width: 100%; max-height: 300px; overflow-y: auto; box-sizing: border-box; padding: 6px; background: #ffffff; border: 1px solid #e6e8eb; border-radius: 12px; box-shadow: 0 12px 32px rgba(0,0,0,.12); z-index: 5;">';
        if (S.attMenu === 'main') {
            h += '<button type="button" class="lw-quick-b d-ink" data-a="attFile" style="' + item + '">Archivo o imagen de tu equipo</button>'
                + '<button type="button" class="lw-quick-b d-ink" data-a="attQuotes" style="' + item + '">Cotización del negocio (PDF)' + (quotes.length ? ' · ' + quotes.length : '') + '</button>';
        } else {
            h += '<button type="button" class="lw-quick-b d-ink" data-a="attBack" style="' + item + ' font-size: 12px; color: #6b7280;">‹ Volver</button>'
                + quotes.map(function (q) {
                    return '<button type="button" class="lw-quick-b d-ink" data-a="attQuote" data-v="' + q.id + '" style="' + item + '"><span style="display: flex; justify-content: space-between; gap: 8px;"><b>' + esc(q.n) + '</b><span style="font-size: 11.5px; color: #6b7280;">' + esc(q.st) + '</span></span>'
                        + (q.deal ? '<span style="display: block; font-size: 11.5px; color: #c2410c; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">Negocio ' + esc(q.deal) + '</span>' : '')
                        + '<span style="display: block; font-size: 11.5px; font-weight: 400; color: #6b7280;">' + esc(q.total) + '</span></button>';
                }).join('')
                + (quotes.length ? '' : '<p style="margin: 0; padding: 8px 10px; font-size: 12.5px; color: #6b7280;">' + (D.selected.customer ? 'Este cliente todavía no tiene cotizaciones.' : 'Este lead no tiene un cliente vinculado, así que no hay cotizaciones que mandar.') + '</p>');
        }
        return h + '</div>';
    }

    function renderComposer() {
        var box = $('[data-lvi-composer]');
        var L = D.selected;
        if (!box || !L) return;
        var wa = L.wa || {};
        var templates = wa.ready && wa.templates;
        var winOpen = wa.ready && wa.windowOpen;
        var mode = S.waMode || (winOpen ? 'text' : 'template');
        if (!templates) mode = 'text';
        if (templates && !winOpen) mode = 'template';
        var h = '<div role="tablist" style="display: flex; align-items: center; gap: 4px; margin-bottom: 8px;">';
        [['whatsapp', 'WhatsApp', '#e6f4ea', '#15803d'], ['correo', 'Correo', '#e8effd', '#1d4ed8'], ['nota', 'Nota interna', '#fef3c7', '#a16207']].forEach(function (t) {
            var on = S.ctab === t[0];
            var ch = t[0] === 'whatsapp' && wa.channel;
            h += '<button type="button" class="lw-tab ' + (on ? 'is-on' : '') + '" role="tab" aria-selected="' + on + '" data-a="ctab" data-v="' + t[0] + '" style="height: 30px; border: 0; border-radius: 7px; background: ' + (on ? t[2] : 'transparent') + '; padding: 0 12px; font: 700 12.5px Inter, sans-serif; color: ' + (on ? t[3] : '#6b7280') + '; cursor: pointer; white-space: nowrap; display: inline-flex; align-items: center;">' + t[1]
                + (ch ? '<span style="margin-left: 4px; padding: 1px 7px; border-radius: 999px; font-size: 9.5px; font-weight: 800; letter-spacing: .04em; background: ' + (wa.channel === 'qr' ? '#dcfce7' : '#e0f2fe') + '; color: ' + (wa.channel === 'qr' ? '#15803d' : '#0369a1') + ';">' + (wa.channel === 'qr' ? 'QR' : 'API') + '</span>' : '') + '</button>';
        });
        h += '<span class="d-mut" style="margin-left: auto; font-size: 11.5px; color: #9ca3af; white-space: nowrap;">Escribe <b style="color: #6b7280;">/</b> para respuestas rápidas</span></div>';
        if (S.ctab === 'whatsapp' && winOpen) h += quickRowHtml();

        if (S.ctab === 'whatsapp') {
            if (!wa.ready) {
                h += '<p style="margin: 0 0 8px; font-size: 12.5px; padding: 8px 10px; border-radius: 8px; background: #e8effd; color: #1d4ed8;">' + esc(wa.reason) + '</p>';
                if (L.waDigits) h += '<a href="https://wa.me/' + esc(L.waDigits) + '" target="_blank" rel="noopener" style="display: inline-flex; align-items: center; height: 30px; padding: 0 12px; border: 1px solid #d4d7dc; border-radius: 8px; background: #ffffff; color: #374151; font: 600 12.5px Inter, sans-serif; text-decoration: none;">Abrir WhatsApp</a>';
            } else if (!CAN.edit) {
                h += '<p style="margin: 0; font-size: 12.5px; color: #6b7280;">No tienes permiso para escribir desde la bandeja.</p>';
            } else {
                h += '<form data-lvi-form="wa" style="margin: 0;">';
                if (templates && !winOpen) h += '<div style="display: flex; flex-direction: column; gap: 2px; margin-bottom: 8px; padding: 12px 14px; border-radius: 12px; background: #fef2f2;"><b style="font-size: 13.5px; font-weight: 800; color: #17191c;">Ventana de 24 h cerrada</b><span style="font-size: 12.5px; color: #6b7280;">Para ' + esc(dash(wa.number)) + ': WhatsApp solo permite plantillas aprobadas hasta que el cliente vuelva a escribir.</span></div>';
                if (templates && winOpen) {
                    h += '<div role="radiogroup" aria-label="Tipo de mensaje" class="d-chip" style="display: inline-flex; gap: 2px; padding: 3px; margin-bottom: 8px; background: #f0f1f3; border-radius: 999px; font-size: 12px; font-weight: 700;">'
                        + [['text', 'Mensaje'], ['template', 'Plantilla']].map(function (m) {
                            var on = mode === m[0];
                            return '<button type="button" role="radio" aria-checked="' + on + '" data-a="waMode" data-v="' + m[0] + '" style="padding: 5px 16px; border: 0; border-radius: 999px; background: ' + (on ? '#ffffff' : 'transparent') + '; color: ' + (on ? '#c2410c' : '#6b7280') + '; box-shadow: ' + (on ? '0 1px 3px rgba(0,0,0,.12)' : 'none') + '; font: 700 12px Inter, sans-serif; cursor: pointer;">' + m[1] + '</button>';
                        }).join('') + '</div>';
                }
                if ((S.waFile || S.waQuote) && mode === 'text') {
                    h += '<div data-lvi-wachip style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">'
                        + (S.waThumb ? '<img src="' + esc(S.waThumb) + '" alt="Vista previa de la imagen" style="width: 52px; height: 52px; object-fit: cover; border-radius: 8px; border: 1px solid #e6e8eb; flex-shrink: 0;">' : '')
                        + '<span style="display: inline-flex; align-items: center; gap: 6px; height: 28px; padding: 0 4px 0 9px; border: 1px solid #fed7aa; border-radius: 8px; background: #fff7ed; color: #9a3412; font-size: 12px; font-weight: 700;">' + svg(IC.doc, 13) + esc(S.waFile ? S.waFile.name : S.waQuote.file)
                        + '<button type="button" data-a="clearFile" aria-label="Quitar archivo" class="lw-x" style="width: 20px; height: 20px; border: 0; border-radius: 6px; background: transparent; color: inherit; cursor: pointer; padding: 0; font-size: 14px; line-height: 1;">×</button></span><span style="font-size: 11.5px; color: #6b7280;">' + (S.waQuote ? esc((S.waQuote.deal ? 'Negocio ' + S.waQuote.deal + ' · ' : '') + S.waQuote.total) + '. ' : '') + 'Se envía con tu mensaje, o solo si lo dejas vacío.</span></div>';
                }
                if (mode === 'text') {
                    h += '<div style="display: flex; align-items: flex-end; gap: 8px; position: relative;">'
                        + '<div class="d-field" style="flex: 1; min-width: 0; display: flex; align-items: flex-end; gap: 4px; border: 1px solid #d4d7dc; background: #ffffff; border-radius: 22px; padding: 4px 8px;">'
                        + '<button type="button" data-a="emoji" title="Emoji" aria-label="Insertar emoji" style="width: 34px; height: 34px; border: 0; background: transparent; color: #6b7280; cursor: pointer; display: flex; align-items: center; justify-content: center; flex-shrink: 0; padding: 0;"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"></circle><path d="M8 14s1.5 2 4 2 4-2 4-2"></path><path d="M9 9.5h.01M15 9.5h.01" stroke-width="2.6"></path></svg></button>';
                    // Adjuntar archivo: solo WhatsApp QR lo envía (la API oficial no), como la bandeja clásica.
                    if (wa.isQr) h += '<button type="button" data-a="attach" title="Adjuntar archivo (imagen, PDF, documento… máx. 16 MB). También puedes pegar una imagen con Ctrl+V o arrastrarla aquí." aria-label="Adjuntar archivo" style="width: 30px; height: 34px; border: 0; background: transparent; color: ' + (S.waFile || S.waQuote ? '#c2410c' : '#6b7280') + '; cursor: pointer; display: flex; align-items: center; justify-content: center; flex-shrink: 0; padding: 0;">' + svg(IC.clip, 19) + '</button>';
                    h += '<textarea class="lw-f d-ink" data-lvi-in="waText" rows="1" maxlength="4000" aria-label="Mensaje de WhatsApp" placeholder="Escribe tu mensaje de WhatsApp…" style="flex: 1; min-width: 0; height: 34px; max-height: 120px; border: 0; outline: none; resize: none; background: transparent; font: 400 14px Inter, sans-serif; color: #17191c; padding: 7px 4px; box-sizing: border-box;">' + esc(S.waText) + '</textarea></div>'
                        + '<button type="submit" title="Enviar por WhatsApp" aria-label="Enviar por WhatsApp" style="' + SEND_BTN + ' background: #22a755;">' + SEND_SVG + '</button>';
                    if (S.attMenu && wa.quotes) h += attMenuHtml(wa.quotes);
                    if (S.emojiOpen) {
                        h += '<div style="position: absolute; left: 0; bottom: 100%; margin-bottom: 6px; display: grid; grid-template-columns: repeat(8, 1fr); gap: 2px; padding: 8px; background: #ffffff; border: 1px solid #e6e8eb; border-radius: 12px; box-shadow: 0 12px 32px rgba(0,0,0,.12); z-index: 5;">'
                            + EMOJIS.map(function (x) { return '<button type="button" class="lw-emo" data-a="emojiPick" data-v="' + x + '" aria-label="Insertar ' + x + '" style="width: 32px; height: 32px; border: 0; background: transparent; border-radius: 8px; font-size: 18px; cursor: pointer; padding: 0;">' + x + '</button>'; }).join('') + '</div>';
                    }
                    h += '</div>';
                } else {
                    h += '<div style="display: flex; align-items: flex-end; gap: 8px;"><div style="flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px;">';
                    if (S.tpls === null || S.tplsFor !== L.id) {
                        h += '<select class="lw-f d-field" disabled style="height: 36px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 8px; font: 400 13.5px Inter, sans-serif; color: #17191c; background: #ffffff;"><option>Cargando plantillas…</option></select>';
                        loadTemplates(L.id);
                    } else {
                        var tObj = S.tpls.filter(function (t) { return t.name === S.tpl; })[0];
                        h += '<select data-f4-select class="lw-f d-field" data-a="tpl" aria-label="Plantilla de WhatsApp" style="height: 36px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 8px; font: 400 13.5px Inter, sans-serif; color: #17191c; background: #ffffff;"><option value="">' + (S.tpls.length ? 'Elige una plantilla aprobada…' : 'No hay plantillas aprobadas') + '</option>'
                            + S.tpls.map(function (t) { return '<option value="' + esc(t.name) + '"' + (t.name === S.tpl ? ' selected' : '') + '>' + esc((t.label || t.name) + ' · ' + (t.language || 'es_MX')) + '</option>'; }).join('') + '</select>';
                        if (tObj) {
                            (tObj.params || []).forEach(function (label, i) {
                                h += '<label style="display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; color: #374151;">{{' + (i + 1) + '}}<input class="lw-f d-field" data-lvi-param="' + i + '" value="' + esc(S.tplParams[i] || '') + '" title="' + esc(label) + '" aria-label="Valor de la variable ' + (i + 1) + '" style="flex: 1; height: 32px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 10px; font: 400 13px Inter, sans-serif; color: #17191c;"></label>';
                            });
                            var body = tObj.body || tObj.text || '';
                            if (body) h += '<p data-lvi-tplprev style="margin: 0; font-size: 12px; color: #6b7280; font-style: italic;">' + esc(tplPreview(body)) + '</p>';
                        }
                    }
                    h += '</div><button type="submit" title="Enviar por WhatsApp" aria-label="Enviar por WhatsApp" style="' + SEND_BTN + ' background: #22a755;">' + SEND_SVG + '</button></div>';
                }
                h += '</form>';
            }
        } else if (S.ctab === 'nota') {
            h += '<form data-lvi-form="nota" style="display: flex; align-items: flex-end; gap: 8px; margin: 0;"><div class="d-note" style="flex: 1; min-width: 0; display: flex; border: 1px dashed #f59e0b; background: #fef3c7; border-radius: 22px; padding: 4px 12px;">'
                + '<textarea class="lw-f d-ink" data-lvi-in="notaText" rows="1" maxlength="2000" aria-label="Nota interna" placeholder="Nota para el equipo (el cliente no la ve)…" style="flex: 1; height: 34px; border: 0; outline: none; resize: none; background: transparent; font: 400 14px Inter, sans-serif; color: #17191c; padding: 7px 0; box-sizing: border-box;">' + esc(S.notaText) + '</textarea></div>'
                + '<button type="submit" title="Guardar nota interna" aria-label="Guardar nota interna"' + (CAN.create ? '' : ' disabled') + ' style="' + SEND_BTN + ' background: #ca8a04;">' + SEND_SVG + '</button></form>';
        }
        box.innerHTML = h;
    }
    function tplPreview(body) {
        return String(body).replace(/\{\{(\d+)\}\}/g, function (m, n) { return S.tplParams[n - 1] || '…'; });
    }
    function loadTemplates(id) {
        if (S.tplsLoading === id) return;
        S.tplsLoading = id;
        SAP.fetchJson(idUrl(U.waTpl, id)).then(function (res) {
            S.tplsLoading = null;
            if (!D.selected || D.selected.id !== id) return;
            S.tpls = res.ok && res.data ? (res.data.templates || []) : [];
            S.tplsFor = id;
            renderComposer();
        });
    }

    // ── panel derecho: ficha del lead ───────────────────────────────────
    var CARD = 'flex-shrink: 0; background: #ffffff; border: 1px solid #e6e8eb; border-radius: 12px; box-shadow: 0 1px 2px rgba(16,24,40,.05); overflow: hidden;';
    var DT = '<dt class="d-mut" style="color: #6b7280;">';
    var DD = 'margin: 0; color: #17191c; font-weight: 600; text-align: right;';
    var FIELD = 'height: 32px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 9px; font: 400 13px Inter, sans-serif; color: #17191c; background: #ffffff;';
    var LBL = 'display: flex; flex-direction: column; gap: 3px; font-size: 12px; font-weight: 600; color: #374151;';
    var PRI_SM = 'height: 30px; padding: 0 12px; border: 1px solid #ff6213; border-radius: 8px; background: #ff6213; color: #ffffff; font: 700 12.5px Inter, sans-serif; cursor: pointer;';
    var SEC_SM = 'height: 30px; padding: 0 12px; border: 1px solid #d4d7dc; border-radius: 8px; background: #ffffff; color: #374151; font: 600 12.5px Inter, sans-serif; cursor: pointer;';
    var openSecs = {};
    function card(key, title, body, open) {
        var isOpen = openSecs[key] != null ? openSecs[key] : open;
        return '<details class="lw-sec d-card" data-sec="' + key + '"' + (isOpen ? ' open' : '') + ' style="' + CARD + '"><summary style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 12px;"><h3 style="margin: 0; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: #9ca3af;">' + esc(title) + '</h3><svg class="chev" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + IC.chev + '"></path></svg></summary>' + body + '</details>';
    }
    function renderInfo() {
        var box = $('[data-lvi-info]');
        var L = D.selected;
        if (!L) { box.innerHTML = ''; emit('info'); return; }
        var h = '<div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;"><span class="d-mut" style="flex: 1; font-size: 12px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: #6b7280;">Ficha del lead</span></div>';

        // Contacto
        var c = '<div style="padding: 0 12px 12px;"><dl style="margin: 0; display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; font-size: 13px;">'
            + DT + 'Empresa</dt><dd class="d-ink" style="' + DD + ' word-break: break-word;">' + esc(dash(L.company)) + '</dd>'
            + DT + 'Cargo</dt><dd style="margin: 0; color: ' + (L.position ? '#17191c' : '#9ca3af') + '; font-weight: 600; text-align: right;">' + esc(L.position || 'Contacto') + '</dd>'
            + DT + 'Teléfono</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(L.phone)) + (L.tel ? '<a class="lw-mini" href="tel:' + esc(L.tel) + '">Llamar</a>' : '') + '</dd>'
            + DT + 'WhatsApp</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(L.waNumber)) + ((L.wa || {}).ready || L.waDigits ? '<button type="button" class="lw-mini" data-a="doWa">Escribir</button>' : '') + '</dd>'
            + DT + 'Correo</dt><dd class="d-ink" style="' + DD + ' word-break: break-all;">' + esc(dash(L.email)) + (L.email ? '<button type="button" class="lw-mini" data-a="openMail">Escribir</button>' : '') + '</dd>'
            + DT + 'Sitio web</dt><dd class="d-ink" style="' + DD + '">' + (L.web ? '<a class="lw-mini" style="margin-left: 0;" href="' + esc(/^https?:\/\//i.test(L.webUrl) ? L.webUrl : 'https://' + L.webUrl) + '" target="_blank" rel="noopener noreferrer">' + esc(L.web) + '</a>' + (L.webCust ? ' ' + custMark('Sitio web guardado en el cliente') : '') : '—') + '</dd></dl>';
        if (L.matches && L.matches.length) {
            c += '<div class="d-line" style="margin-top: 10px; padding: 8px 10px; border: 1px dashed #e5e7eb; border-radius: 10px; background: #f8fafc; display: grid; gap: 6px;"><p style="margin: 0; font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: #6b7280;">Coincidencias</p>'
                + L.matches.map(function (m) {
                    return '<div style="display: grid; gap: 4px;"><span style="font-size: 11px; font-weight: 700; color: #6b7280;">' + esc(m.l) + '</span><div style="display: flex; flex-wrap: wrap; gap: 4px;">'
                        + m.items.map(function (it) {
                            var cl = it.type === 'cliente';
                            return '<a class="lw-chipm" href="' + esc(it.url) + '" title="' + esc(it.sub) + '"' + (it.type !== 'lead' ? ' target="_blank" rel="noopener"' : '') + ' style="display: inline-flex; align-items: center; gap: 5px; max-width: 100%; padding: 3px 8px 3px 3px; border: 1px solid #e5e7eb; border-radius: 999px; background: #ffffff; color: #111827; font: 600 11.5px Inter, sans-serif; cursor: pointer;"><em style="flex-shrink: 0; font-style: normal; font-size: 9.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .03em; padding: 2px 6px; border-radius: 999px; background: ' + (cl ? '#dcfce7' : '#e0e7ff') + '; color: ' + (cl ? '#166534' : '#3730a3') + ';">' + ({ cliente: 'Cliente', lead: 'Lead', proveedor: 'Proveedor' }[it.type] || it.type) + '</em><span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' + esc(it.t) + '</span></a>';
                        }).join('') + '</div></div>';
                }).join('') + '</div>';
        }
        if (CAN.edit) {
            var ce = S.ce || L.contact;
            c += '<details class="lw-sum" data-lvi-edit style="margin-top: 10px;"' + (S.editOpen ? ' open' : '') + '><summary style="display: inline-flex; align-items: center; height: 30px; padding: 0 12px; border: 1px solid #d4d7dc; border-radius: 8px; background: #ffffff; font: 600 12.5px Inter, sans-serif; color: #374151;">Editar contacto</summary>'
                + '<form data-lvi-form="contact" style="display: flex; flex-direction: column; gap: 8px; margin-top: 10px;">'
                + [['name', 'Nombre', ''], ['position', 'Cargo', 'Ej. Contacto, Compras, Gerente de mantenimiento'], ['company', 'Empresa', 'Nombre de la empresa'], ['phone', 'Teléfono', '449 123 4567'], ['whatsapp', 'WhatsApp', 'Vacío = el mismo que el teléfono'], ['email', 'Correo', 'correo@empresa.com'], ['website', 'Sitio web', 'www.empresa.com']].map(function (f) {
                    return '<label style="' + LBL + '">' + f[1] + '<input class="lw-f d-field" name="' + f[0] + '" value="' + esc(ce[f[0]] || '') + '" placeholder="' + esc(f[2]) + '" style="' + FIELD + '"></label>';
                }).join('')
                + '<p style="margin: 0; font-size: 11.5px; color: #6b7280;">Sin lada se asume México (+52).</p><div style="display: flex; justify-content: flex-end;"><button type="submit" style="' + PRI_SM + '">Guardar datos</button></div></form></details>';
        }
        c += '</div>';
        h += card('contacto', 'Contacto', c, true);

        // Etiquetas
        var t = '<div style="padding: 0 12px 12px; display: flex; flex-wrap: wrap; gap: 6px; align-items: center;">'
            + (L.tags || []).map(function (g) {
                var col = tagColors(g.color);
                return '<span style="display: inline-flex; align-items: center; gap: 4px; height: 24px; padding: 0 ' + (CAN.edit ? '4px' : '9px') + ' 0 9px; border-radius: 999px; background: ' + col.bg + '; color: ' + col.fg + '; font-size: 12px; font-weight: 700;">' + esc(g.name)
                    + (CAN.edit ? '<button type="button" data-a="tagDel" data-v="' + g.id + '" data-n="' + esc(g.name) + '" aria-label="Quitar etiqueta ' + esc(g.name) + '" style="width: 18px; height: 18px; border: 0; border-radius: 50%; background: transparent; color: inherit; cursor: pointer; padding: 0; display: inline-flex; align-items: center; justify-content: center;"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg></button>' : '') + '</span>';
            }).join('');
        if (CAN.edit) {
            t += '<span class="lvi-tagf"><input class="lw-f d-field" data-lvi-in="tagDraft" data-lvi-tagin value="' + esc(S.tagDraft) + '" list="lvi-tag-list" aria-label="Agregar etiqueta. F4 abre la lista" placeholder="Agregar etiqueta (F4)"><button type="button" class="lvi-tagf__lupa" data-a="tagF4" title="Elegir etiquetas de la lista (F4)" aria-label="Elegir etiquetas de la lista" aria-haspopup="dialog"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"></path></svg></button></span>'
                + '<datalist id="lvi-tag-list">' + (D.tagOptions || []).map(function (o) { return '<option value="' + esc(o.name) + '"></option>'; }).join('') + '</datalist>';
        } else if (!(L.tags || []).length && !(L.custTags || []).length) {
            t += '<span style="font-size: 12.5px; color: #6b7280;">—</span>';
        }
        if ((L.custTags || []).length) {
            t += '<span style="width: 100%; display: flex; flex-wrap: wrap; gap: 6px; align-items: center;">' + custMark('Se cambian en el cliente')
                + L.custTags.map(function (g) { return tagPill(g, 24); }).join('') + '</span>';
        }
        t += '</div>';
        h += card('etiquetas', 'Etiquetas', t, true);

        // Lead
        var sel = 'height: 34px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 8px; font: 400 13.5px Inter, sans-serif; color: #17191c; background: #ffffff;';
        var l = '<div style="padding: 0 12px 12px; display: flex; flex-direction: column; gap: 10px;">'
            + '<label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; color: #374151;">Etapa (Embudo de Venta)<select class="lw-f d-field" data-a="stageSel"' + (CAN.edit && (L.stages || []).length ? ' data-f4-select' : ' disabled') + ' style="' + sel + '">'
            + ((L.stages || []).length ? L.stages.map(function (s) { return '<option value="' + s.id + '"' + (s.id === L.stageId ? ' selected' : '') + '>' + esc(s.name) + '</option>'; }).join('') : '<option>—</option>') + '</select></label>'
            + '<label style="display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; color: #374151;">Responsable<select class="lw-f d-field" data-a="assignSel"' + (CAN.edit ? ' data-f4-select' : ' disabled') + ' style="' + sel + '"><option value="">Sin asignar</option>'
            + (D.users || []).map(function (u) { return '<option value="' + u.id + '"' + (String(u.id) === String(L.assignee) ? ' selected' : '') + '>' + esc(u.name) + '</option>'; }).join('') + '</select></label>'
            + '<dl style="margin: 0; display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; font-size: 13px;">' + DT + 'Creado</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(L.created)) + '</dd></dl></div>';
        h += card('lead', 'Lead', l, true);

        // Negocio
        var deals = L.deals || [];
        var n = '<div style="padding: 0 12px 12px; display: flex; flex-direction: column; gap: 10px;">';
        if (!L.customer) {
            n += '<p class="d-mut" style="margin: 0; font-size: 12.5px; color: #6b7280;">Para crear un negocio primero agrega al lead como cliente: así el negocio nace con sus datos ya dados de alta.</p>'
                + '<button type="button" data-a="openCust"' + (CAN.edit && CAN.clients && U.customer ? '' : ' disabled title="Necesitas permiso para crear clientes"') + ' style="align-self: flex-start; ' + SEC_SM + '">Agregar como cliente</button>';
        } else {
            if (!deals.length) {
                n += '<dl style="margin: 0; display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; font-size: 13px;">'
                    + '<dt style="color: #6b7280;">Cliente</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(L.customer.name)) + '</dd>'
                    + '<dt style="color: #6b7280;">Empresa</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(L.customer.company)) + '</dd>'
                    + '<dt style="color: #6b7280;">Correo</dt><dd class="d-ink" style="' + DD + ' word-break: break-all;">' + esc(dash(L.customer.email)) + '</dd></dl>';
            }
            if (CAN.edit && CAN.deals) {
                var ndOpen = S.newDealOpen != null ? S.newDealOpen : !deals.length;
                n += '<details class="lw-sum" data-lvi-newdeal' + (ndOpen ? ' open' : '') + ' style="border: 1px dashed #e6e8eb; border-radius: 10px; padding: 8px 10px;"><summary style="font-size: 12.5px; font-weight: 700; color: #c2410c;"><span aria-hidden="true">+</span> Nuevo negocio</summary>'
                    + '<form data-lvi-form="deal" style="display: flex; flex-direction: column; gap: 8px; margin-top: 8px;">'
                    + '<label style="' + LBL + '">Nombre del negocio<input class="lw-f d-field" name="name" maxlength="255" value="' + esc(S.nd.name) + '" placeholder="' + esc(L.dealPlaceholder) + '" style="' + FIELD + '"></label>'
                    + '<div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px;"><label style="' + LBL + '">Monto estimado<input class="lw-f d-field" name="amount" value="' + esc(S.nd.amount) + '" inputmode="decimal" placeholder="0.00" style="' + FIELD + '"></label>'
                    + '<label style="' + LBL + '">Moneda<select data-f4-select class="lw-f d-field" name="currency" style="' + FIELD + ' padding: 0 6px;"><option value="MXN"' + (S.nd.currency === 'MXN' ? ' selected' : '') + '>MXN</option><option value="USD"' + (S.nd.currency === 'USD' ? ' selected' : '') + '>USD</option></select></label></div>'
                    + '<button type="submit" style="align-self: flex-start; ' + PRI_SM + '">Crear negocio</button></form></details>';
            }
            deals.forEach(function (d, i) {
                n += '<details class="lw-sum"' + (i === 0 ? ' open' : '') + ' style="border: 1px solid #e6e8eb; border-radius: 10px; padding: 8px 10px;"><summary style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 12px;">'
                    + (d.url ? '<a href="' + esc(d.url) + '" data-sap-nav style="font-weight: 800; color: #c2410c; text-decoration: none;">' + esc(d.folio) + '</a>' : '<span style="font-weight: 800; color: #c2410c;">' + esc(d.folio) + '</span>')
                    + '<span class="d-txt" style="flex: 1; min-width: 0; color: #374151; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' + esc(dash(d.name)) + '</span><span style="font-size: 11px; font-weight: 700; color: #9a3412; background: #fff1e6; padding: 1px 6px; border-radius: 5px;">' + esc(d.stage) + '</span><strong class="d-ink" style="width: 100%; color: #17191c;">' + esc(d.amt) + '</strong></summary>'
                    + '<div style="margin-top: 8px; display: flex; flex-direction: column; gap: 6px;"><h4 style="margin: 0; font-size: 11px; font-weight: 800; color: #6b7280; text-transform: uppercase; letter-spacing: .04em;">Cotizaciones (' + d.quotes.length + ')</h4>'
                    + d.quotes.map(function (q) {
                        return '<div style="display: flex; align-items: center; gap: 6px; font-size: 12px;">' + (q.url ? '<a class="lw-mini" style="margin-left: 0;" href="' + esc(q.url) + '" data-sap-nav>' + esc(q.n) + '</a>' : '<span>' + esc(q.n) + '</span>') + '<span style="flex: 1; color: #6b7280;">' + esc(q.meta) + '</span>'
                            + (CAN.edit && CAN.dealsEdit ? '<button type="button" class="lw-x" data-a="unlink" data-deal="' + d.id + '" data-quote="' + q.id + '" data-n="' + esc(q.n) + '" data-folio="' + esc(d.folio) + '" title="Quitar del negocio" aria-label="Quitar ' + esc(q.n) + ' del negocio" style="width: 22px; height: 22px; border: 0; border-radius: 6px; background: transparent; color: #6b7280; cursor: pointer; font-size: 15px; line-height: 1;">×</button>' : '') + '</div>';
                    }).join('')
                    + (d.quotes.length ? '' : '<p style="margin: 0; font-size: 12px; color: #6b7280;">Aún no hay cotizaciones ligadas. El monto del negocio se toma de la cotización más reciente.</p>')
                    + (d.newQuote ? '<button type="button" data-a="newQuote" data-url="' + esc(d.newQuote) + '" style="align-self: flex-start; height: 30px; padding: 0 12px; border: 1px solid #ff6213; border-radius: 8px; background: #ff6213; color: #ffffff; font: 700 12px Inter, sans-serif; cursor: pointer;">+ Crear cotización</button>' : '')
                    + '</div></details>';
            });
        }
        n += '</div>';
        h += card('negocio', deals.length ? 'Negocios (' + deals.length + ')' : 'Negocio', n, true);

        // Origen
        var o = L.origin || {};
        h += card('origen', 'Origen', '<div style="padding: 0 12px 12px;"><dl style="margin: 0; display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; font-size: 13px;">'
            + '<dt style="color: #6b7280;">Fuente</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(o.fuente)) + '</dd>'
            + '<dt style="color: #6b7280;">Llegó por</dt><dd class="d-ink" style="' + DD + '">' + esc(o.canal || 'Sin dato') + (o.canalCust ? ' ' + custMark('«Llegó por» guardado en el cliente') : '') + '</dd>'
            + '<dt style="color: #6b7280;">Página de entrada</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(o.pagina)) + '</dd>'
            + '<dt style="color: #6b7280;">Campaña</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(o.camp)) + '</dd>'
            + '<dt style="color: #6b7280;">Palabra clave</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(o.kw)) + '</dd>'
            + '<dt style="color: #6b7280;">GCLID capturado</dt><dd class="d-ink" style="' + DD + '">' + esc(dash(o.gclid)) + '</dd></dl></div>', false);

        // Cotizaciones del cliente (solo con permiso de cotizaciones)
        if (L.cquotes !== null && L.cquotes !== undefined) {
            var cq = '<div style="padding: 0 12px 12px; display: flex; flex-direction: column; gap: 8px;">'
                + L.cquotes.map(function (q) {
                    return '<div style="display: flex; align-items: flex-start; gap: 8px;"><div style="flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px;">'
                        + (q.url ? '<a class="lw-mini" style="margin-left: 0; text-align: left;" href="' + esc(q.url) + '" data-sap-nav>' + esc(q.n) + '</a>' : '<span>' + esc(q.n) + '</span>')
                        + '<span style="font-size: 12px; color: #6b7280;"><b class="d-ink" style="color: #17191c;">' + esc(q.total) + '</b> · ' + esc(q.st) + '</span><span style="font-size: 12px; color: #6b7280;">Válida hasta ' + esc(q.valid) + '</span></div>'
                        + '<div style="flex: none; display: flex; align-items: center;">'
                        + (q.deal ? '<a href="' + esc(q.dealUrl || '#') + '" data-sap-nav style="display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: #e8f1fd; color: #1d4ed8; white-space: nowrap; text-decoration: none;">En negocio ' + esc(q.deal) + '</a>' : '')
                        + (q.following ? '<span style="display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: #e8f7ee; color: #15803d; white-space: nowrap;">En seguimiento</span>' : '')
                        + (q.canFollow && q.followUrl ? '<button type="button" data-a="follow" data-url="' + esc(q.followUrl) + '" data-n="' + esc(q.n) + '" style="height: 28px; padding: 0 10px; border: 1px solid #d4d7dc; border-radius: 8px; background: #ffffff; color: #374151; font: 600 12px Inter, sans-serif; cursor: pointer; white-space: nowrap;">Dar seguimiento</button>' : '')
                        + '</div></div>';
                }).join('')
                + (L.cquotes.length ? '' : '<p style="margin: 0; font-size: 12.5px; color: #6b7280;">Este contacto no tiene cotizaciones.</p>') + '</div>';
            h += card('cotizaciones', 'Cotizaciones del cliente (' + L.cquotes.length + ')', cq, false);
        }

        // Notas
        var nt = '<div style="padding: 0 12px 12px;">';
        if (CAN.create) {
            nt += '<form data-lvi-form="note" style="margin: 0;"><textarea class="lw-f d-field" data-lvi-in="noteDraft" rows="3" aria-label="Nota interna" placeholder="Escribe una nota interna…" style="width: 100%; box-sizing: border-box; border: 1px solid #d4d7dc; border-radius: 8px; padding: 8px 10px; font: 400 13.5px Inter, sans-serif; color: #17191c; resize: vertical; background: #ffffff;">' + esc(S.noteDraft) + '</textarea>'
                + '<div style="display: flex; justify-content: flex-end; margin-top: 6px;"><button type="submit" style="' + PRI_SM + '">Guardar nota</button></div></form>';
        }
        if ((L.notes || []).length) {
            nt += '<ul style="list-style: none; margin: 12px 0 0; padding: 0; max-height: 320px; overflow-y: auto; display: flex; flex-direction: column; gap: 8px;">'
                + L.notes.map(function (x) { return '<li class="d-note" style="padding: 8px 10px; border-radius: 8px; background: #fffbea; border: 1px solid #f6e3a1; font-size: 13px; color: #17191c;"><p class="d-ink" style="margin: 0 0 4px; word-break: break-word; white-space: pre-wrap;">' + esc(x.b) + '</p><span style="font-size: 11px; color: #6b7280;">' + esc(x.meta) + '</span></li>'; }).join('') + '</ul>';
        } else if (!CAN.create) {
            nt += '<p style="margin: 0; font-size: 12.5px; color: #6b7280;">—</p>';
        }
        nt += '</div>';
        h += card('notas', (L.notes || []).length ? 'Notas (' + L.notes.length + ')' : 'Notas', nt, true);

        // Tareas
        var tasks = L.tasks || [];
        var tk = '<div style="padding: 0 12px 12px; display: flex; flex-direction: column;">'
            + tasks.map(function (x, i) {
                return '<a class="lw-task d-line" href="' + esc(x.url || '#') + '" data-sap-nav style="display: flex; flex-direction: column; gap: 2px; text-align: left; border: 0; border-top: ' + (i ? '1px solid #eef0f2' : '0') + '; padding: ' + (i ? '8px 0 0' : '0') + '; margin: 0; background: transparent; font-family: inherit; font-size: 13px; color: #17191c; cursor: pointer;">'
                    + (i === 0 && tasks.length > 1 ? '<em style="font-style: normal; font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: #c2410c;">Próxima</em>' : '')
                    + '<b class="d-ink">' + esc(x.t) + '</b><span style="font-size: 11.5px; color: #6b7280;">Vence ' + esc(x.due) + (x.late ? ' · <i style="font-style: normal; font-weight: 700; color: #b91c1c;">vencida</i>' : '') + ' · ' + esc(x.who) + '</span></a>';
            }).join('')
            + (tasks.length ? '' : '<p style="margin: 0; font-size: 12.5px; color: #6b7280;">Sin tareas pendientes.</p>')
            + (CAN.edit ? '<button type="button" data-a="openTask" style="align-self: flex-start; margin-top: 10px; ' + SEC_SM + '">+ Crear tarea</button>' : '') + '</div>';
        h += card('tareas', tasks.length ? 'Tareas (' + tasks.length + ')' : 'Tareas', tk, true);

        // Bitácora
        var log = L.log || [];
        h += card('bitacora', 'Bitácora (' + log.length + ')', '<ul style="list-style: none; margin: 0; padding: 4px 10px 8px 14px; max-height: 340px; overflow-y: auto; font-size: 12px; line-height: 1.35;">'
            + (log.length ? log.map(function (g) {
                return '<li class="d-line" style="position: relative; padding: 5px 0 7px 12px; border-left: 2px solid #e6e8eb;"><span aria-hidden="true" style="position: absolute; left: -4px; top: 9px; width: 6px; height: 6px; border-radius: 50%; background: ' + g.dot + '; box-shadow: 0 0 0 2px #ffffff;"></span>'
                    + '<span style="display: block; font-size: 10.5px; color: #6b7280; font-variant-numeric: tabular-nums;">' + esc(g.at) + '</span>'
                    + '<span class="d-ink" title="' + esc(g.t) + '" style="display: block; font-size: 12px; font-weight: 600; color: #17191c; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' + esc(g.t) + '</span>'
                    + (g.d ? '<div class="lw-log-d" title="' + esc(g.d) + '" style="margin-top: 1px; font-size: 11.5px; color: #6b7280; overflow-wrap: anywhere;">' + esc(g.d) + '</div>' : '')
                    + (g.by ? '<div style="margin-top: 1px; font-size: 10.5px; color: #6b7280; font-style: italic;">por ' + esc(g.by) + '</div>' : '') + '</li>';
            }).join('') : '<li style="padding: 8px 0; font-size: 12px; color: #6b7280;">Sin movimientos.</li>') + '</ul>', true);

        if (L.customer && L.customer.url) {
            h += '<a href="' + esc(L.customer.url) + '" data-sap-nav class="d-surf d-ink" style="flex-shrink: 0; width: 100%; height: 40px; border-radius: 10px; font: 700 13.5px Inter, sans-serif; background: #ffffff; border: 1px solid #e6e8eb; color: #17191c; cursor: pointer; display: flex; align-items: center; justify-content: center; text-decoration: none; box-sizing: border-box;">Ver cliente</a>';
        }
        var keep = box.scrollTop;
        box.innerHTML = h;
        emit('info');
        box.scrollTop = keep;
    }

    // ── modales ─────────────────────────────────────────────────────────
    function overlay(inner, dim) {
        return '<div style="position: absolute; inset: 0; z-index: 40; display: flex; align-items: center; justify-content: center; padding: 20px;"><div data-a="closeModal" style="position: absolute; inset: 0; background: ' + (dim || 'rgba(17, 19, 22, .45)') + ';"></div>' + inner + '</div>';
    }
    var MLBL = 'font-size: 11.5px; font-weight: 800; color: #6b7280;';
    var MIN = 'height: 36px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 10px; font: 400 14px Inter, sans-serif; color: #17191c;';
    var XBTN = 'border: 0; background: transparent; width: 34px; height: 34px; border-radius: 10px; font-size: 24px; line-height: 1; color: #6b7280; cursor: pointer;';
    function renderModal() {
        var host = $('[data-lvi-modal]');
        var L = D.selected;
        if (!S.modal || (!L && S.modal !== 'quote')) { host.innerHTML = ''; return; }
        var h = '';
        if (S.modal === 'mail') h = mailModal(L);
        else if (S.modal === 'close') {
            h = overlay('<div role="dialog" aria-modal="true" aria-labelledby="lwcm-t" style="position: relative; width: 420px; background: #ffffff; color: #17191c; border-radius: 16px; padding: 26px 24px 20px; box-shadow: 0 24px 60px rgba(0,0,0,.22); text-align: center; box-sizing: border-box;">'
                + '<div aria-hidden="true" style="width: 54px; height: 54px; margin: 0 auto 14px; border-radius: 50%; display: grid; place-items: center; background: #fff1e8; color: #ff6213;"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path><path d="m9 10 2 2 4-4"></path></svg></div>'
                + '<h3 id="lwcm-t" style="margin: 0 0 6px; font-size: 18px; font-weight: 800;">¿Cerrar esta conversación?</h3>'
                + '<p style="margin: 0 0 14px; font-size: 14px; color: #4b5563; line-height: 1.45;"><span style="display: block; font-weight: 700; color: #17191c; margin-bottom: 2px;">' + esc(L.name) + '</span>Saldrá de la bandeja y de los contadores.</p>'
                + '<ul style="list-style: none; margin: 0 0 20px; padding: 12px 14px; border-radius: 12px; background: #f6f7f9; text-align: left; font-size: 13px; color: #374151;">'
                + ['Vuelve sola en cuanto el cliente escriba o llame de nuevo.', 'No cambia su etapa en el embudo ni su responsable.', 'La puedes ver y reabrir desde el filtro «Cerradas».'].map(function (x) { return '<li style="display: flex; gap: 9px; align-items: flex-start; padding: 3px 0; line-height: 1.4;"><span style="flex: 0 0 7px; height: 7px; margin-top: 6px; border-radius: 50%; background: #ff6213;"></span>' + x + '</li>'; }).join('')
                + '</ul><div style="display: flex; gap: 10px;"><button type="button" data-a="closeModal" style="flex: 1; border-radius: 10px; padding: 11px 14px; font: 700 14px Inter, sans-serif; cursor: pointer; background: #ffffff; border: 1px solid #e3e5e8; color: #374151;">Cancelar</button>'
                + '<button type="button" data-a="confirmClose" style="flex: 1; border-radius: 10px; padding: 11px 14px; font: 700 14px Inter, sans-serif; cursor: pointer; background: #ff6213; border: 1px solid #ff6213; color: #ffffff;">Sí, cerrar conversación</button></div></div>');
        } else if (S.modal === 'task') h = taskModal(L);
        else if (S.modal === 'cust') h = custModal(L);
        else if (S.modal === 'quote') {
            h = overlay('<div role="dialog" aria-modal="true" aria-label="Nueva cotización" style="position: relative; width: min(1180px, 100%); height: min(820px, 100%); background: #ffffff; border-radius: 16px; box-shadow: 0 24px 70px rgba(0,0,0,.35); overflow: hidden; display: flex; flex-direction: column;">'
                + '<header style="display: flex; align-items: center; justify-content: space-between; padding: 10px 16px; border-bottom: 1px solid #eef0f2;"><b style="font-size: 15px; color: #17191c;">Nueva cotización</b><button type="button" data-a="closeModal" aria-label="Cerrar" class="lw-x" style="' + XBTN + '">×</button></header>'
                + '<iframe class="lvi-frame" title="Nueva cotización" src="' + esc(S.quoteUrl) + '"></iframe></div>', 'rgba(15, 18, 24, .55)');
        }
        host.innerHTML = h;
        var f = host.querySelector('input:not([type="hidden"]):not([type="checkbox"]), textarea, select');
        if (f && S.modal !== 'mail') f.focus();
    }

    function mailModal(L) {
        var M = L.mail || {};
        var mf = S.mf;
        var h = '<div role="dialog" aria-modal="true" aria-labelledby="lwm-title" style="position: relative; display: flex; flex-direction: column; width: 1180px; max-width: 100%; height: 780px; max-height: 100%; background: #ffffff; color: #374151; border-radius: 16px; box-shadow: 0 24px 70px rgba(0,0,0,.35); overflow: hidden;">'
            + '<header style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 20px; border-bottom: 1px solid #eef0f2; flex-shrink: 0;"><div style="min-width: 0;"><span style="display: block; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #1d4ed8;">Nuevo correo</span><h2 id="lwm-title" style="margin: 2px 0 0; font-size: 18px; font-weight: 800; color: #17191c;">' + esc(L.name) + '</h2></div>'
            + '<button type="button" data-a="closeModal" aria-label="Cerrar" class="lw-x" style="border: 0; background: transparent; width: 36px; height: 36px; border-radius: 10px; font-size: 26px; line-height: 1; color: #6b7280; cursor: pointer;">×</button></header>'
            + '<div style="flex: 1; min-height: 0; display: grid; grid-template-columns: 380px minmax(0, 1fr);">'
            + '<aside aria-label="Resumen de la conversación" style="display: flex; flex-direction: column; min-height: 0; border-right: 1px solid #eef0f2; background: #f6f2ec;">'
            + '<div style="display: flex; align-items: center; gap: 10px; padding: 12px 16px; background: #ffffff; border-bottom: 1px solid #eef0f2;"><span aria-hidden="true" style="width: 34px; height: 34px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #fff4ec; color: #c2410c; font-size: 13px; font-weight: 800; flex-shrink: 0;">' + esc(initials(L.name)) + '</span>'
            + '<span style="display: flex; flex-direction: column; min-width: 0;"><b style="font-size: 13.5px; color: #17191c;">' + esc(L.name) + '</b><small style="font-size: 11.5px; color: #6b7280;">' + esc(L.company || L.email || '') + '</small></span></div>'
            + '<p style="margin: 0; padding: 8px 16px 0; font-size: 11px; font-weight: 700; color: #6b7280;">Resumen de la conversación · últimos mensajes</p>'
            + '<div data-lvi-sum style="flex: 1; min-height: 0; overflow-y: auto; padding: 8px 14px 16px; display: flex; flex-direction: column; gap: 4px; background-image: radial-gradient(rgba(120, 90, 60, .08) 1px, transparent 1px); background-size: 18px 18px;">'
            + (L.thread || []).slice(-14).map(function (e, i) {
                if (e.k === 'day') return '<div style="display: flex; justify-content: center; margin: 8px 0 4px;"><span style="font-size: 11.5px; font-weight: 700; color: #6b7280; background: #ffffff; padding: 4px 12px; border-radius: 8px;">' + esc(e.t) + '</span></div>';
                if (e.k !== 'msg') return e.k === 'ev' ? '<div style="display: flex; justify-content: center; margin: 4px 0;"><span style="background: rgba(255,255,255,.7); color: #6b7280; font-size: 11.5px; padding: 3px 10px; border-radius: 8px;">' + esc(e.t) + '</span></div>' : '';
                var out = e.out, isNote = e.ch === 'nota';
                return '<div style="display: flex; justify-content: ' + (out ? 'flex-end' : 'flex-start') + '; margin-top: 4px;"><button type="button" data-a="sumToggle" style="max-width: 94%; text-align: left; font: 400 13px Inter, sans-serif; line-height: 1.4; color: #17191c; background: ' + (isNote ? '#fef3c7' : (out ? '#ffe8d6' : '#ffffff')) + '; border: ' + (isNote ? '1px dashed #f59e0b' : '0') + '; border-radius: ' + (isNote ? '10px' : (out ? '14px 4px 14px 14px' : '4px 14px 14px 14px')) + '; padding: 6px 9px 4px 10px; box-shadow: 0 1px 1px rgba(0,0,0,.07); cursor: pointer; display: flex; flex-direction: column; gap: 2px;">'
                    + (e.ch === 'correo' && e.title ? '<b style="font-size: 12px; font-weight: 800;">' + esc(e.title) + '</b>' : '')
                    + (isNote ? '<span style="font-size: 11px; font-weight: 800; color: #a16207;">' + esc(e.title) + '</span>' : '')
                    + '<span data-clamp style="white-space: pre-wrap; word-break: break-word; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 6; overflow: hidden;">' + esc(e.body || (e.media ? '(' + (e.media.name || 'archivo') + ')' : '')) + '</span>'
                    + '<span style="align-self: flex-end; font-size: 10.5px; color: #9ca3af;">' + esc(e.at) + '</span></button></div>';
            }).join('') + '</div></aside>'
            + '<div style="min-width: 0; min-height: 0; overflow-y: auto; padding: 16px 22px 0;">';
        if (!M.canSend) {
            h += '<p style="margin: 0 0 8px; font-size: 12.5px; padding: 8px 10px; border-radius: 8px; background: #e8effd; color: #1d4ed8;">' + esc(M.reason || 'El envío de correo no está disponible: este lead no tiene correo.') + '</p>';
        } else {
            var e = mf.errs || {};
            h += '<form data-lvi-form="mail" style="display: flex; flex-direction: column; gap: 12px;">'
                + (M.isReply ? '<p style="display: flex; align-items: center; gap: 6px; margin: 0; padding: 6px 10px; border-radius: 8px; background: #e8effd; color: #1d4ed8; font-size: 12px; font-weight: 700;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + IC.reply1 + '"></path><path d="' + IC.reply2 + '"></path></svg> Responde al último correo del cliente</p>' : '')
                + '<div style="display: flex; align-items: baseline; gap: 8px;"><span style="' + MLBL + '">De</span><span style="font-size: 13px; color: #374151;">' + esc(dash(M.from)) + '</span></div>'
                + '<div style="display: flex; flex-direction: column; gap: 4px;"><div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;"><label for="lwe-to" style="' + MLBL + '">Para</label>' + (mf.ccOn ? '' : '<button type="button" data-a="showCc" style="border: 0; background: transparent; padding: 2px 4px; font: 800 12px Inter, sans-serif; color: #1d4ed8; cursor: pointer;">+ Cc</button>') + '</div>'
                + '<input id="lwe-to" class="lw-f" data-mf="to" value="' + esc(mf.to) + '" placeholder="correo@empresa.com" aria-invalid="' + !!e.to + '" style="' + MIN + ' border-color: ' + (e.to ? '#dc2626' : '#d4d7dc') + ';">' + (e.to ? '<p role="alert" style="margin: 0; font-size: 12px; font-weight: 600; color: #b91c1c;">' + esc(e.to) + '</p>' : '') + '</div>'
                + (mf.ccOn ? '<div style="display: flex; flex-direction: column; gap: 4px;"><label for="lwe-cc" style="' + MLBL + '">Cc</label><input id="lwe-cc" class="lw-f" data-mf="cc" value="' + esc(mf.cc) + '" placeholder="uno@empresa.com, otro@empresa.com" style="' + MIN + '"><p style="margin: 0; font-size: 11.5px; color: #6b7280;">Hasta 5 correos, separados por coma.</p>' + (e.cc ? '<p role="alert" style="margin: 0; font-size: 12px; font-weight: 600; color: #b91c1c;">' + esc(e.cc) + '</p>' : '') + '</div>' : '')
                + '<div style="display: flex; flex-direction: column; gap: 4px;"><label for="lwe-tpl" style="' + MLBL + '">Plantilla</label><select data-f4-select id="lwe-tpl" class="lw-f" data-a="mailTpl" style="' + MIN + ' padding: 0 8px; background: #ffffff;"><option value="">Sin plantilla</option>'
                + (M.templates || []).map(function (o) { return '<option value="' + o.v + '"' + (String(o.v) === String(mf.tpl) ? ' selected' : '') + '>' + esc(o.t) + '</option>'; }).join('') + '</select>'
                + (mf.tplMsg ? '<p role="status" style="margin: 0; font-size: 11.5px; color: #6b7280;">' + esc(mf.tplMsg) + '</p>' : '') + '</div>'
                + '<div style="display: flex; flex-direction: column; gap: 4px;"><label for="lwe-subj" style="' + MLBL + '">Asunto</label><input id="lwe-subj" class="lw-f" data-mf="subj" value="' + esc(mf.subj) + '" maxlength="200" aria-invalid="' + !!e.subj + '" style="' + MIN + ' border-color: ' + (e.subj ? '#dc2626' : '#d4d7dc') + ';">' + (e.subj ? '<p role="alert" style="margin: 0; font-size: 12px; font-weight: 600; color: #b91c1c;">' + esc(e.subj) + '</p>' : '') + '</div>'
                + '<div aria-label="Respuestas rápidas" style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">'
                + (L.mailQuick || []).map(function (k, i) { return '<button type="button" class="lw-quick-b" data-a="mailQuick" data-v="' + i + '" title="' + esc(k.text) + '" style="height: 28px; padding: 0 11px; border: 1px solid #fed7aa; border-radius: 14px; background: #fff7ed; color: #9a3412; font: 700 12px Inter, sans-serif; cursor: pointer; white-space: nowrap;">' + esc(k.l) + '</button>'; }).join('')
                + (U.replies ? '<a href="' + esc(U.replies) + '" data-sap-nav style="border: 0; background: transparent; font: 700 12px Inter, sans-serif; color: #6b7280; cursor: pointer; text-decoration: none;">Configurar</a>' : '') + '</div>'
                + '<div style="display: flex; flex-direction: column; gap: 4px;"><label for="lwe-body" style="' + MLBL + '">Mensaje</label><textarea id="lwe-body" class="lw-f" data-mf="body" rows="9" maxlength="20000" placeholder="Escribe el correo…" aria-invalid="' + !!e.body + '" style="min-height: 200px; resize: vertical; border: 1px solid ' + (e.body ? '#dc2626' : '#d4d7dc') + '; border-radius: 8px; padding: 8px 10px; font: 400 14px Inter, sans-serif; line-height: 1.45; color: #17191c;">' + esc(mf.body) + '</textarea>' + (e.body ? '<p role="alert" style="margin: 0; font-size: 12px; font-weight: 600; color: #b91c1c;">' + esc(e.body) + '</p>' : '') + '</div>'
                + '<div style="display: flex; flex-direction: column; gap: 4px;"><span style="' + MLBL + '">Firma</span><div role="note" style="white-space: pre-line; font-size: 12.5px; line-height: 1.45; color: #6b7280; border-left: 3px solid #e6e8eb; padding: 4px 10px; background: #f0f1f3; border-radius: 0 6px 6px 0;">' + esc(dash(M.signature)) + '</div><p style="margin: 0; font-size: 11.5px; color: #6b7280;">Se agrega al final del correo.</p></div>'
                + ((M.quotes || []).length ? '<fieldset style="margin: 0; padding: 0; border: 0; display: flex; flex-direction: column; gap: 4px;"><legend style="' + MLBL + ' padding: 0; margin-bottom: 4px;">Adjuntar cotización (PDF)</legend>'
                    + M.quotes.map(function (q) { return '<label style="display: flex; align-items: flex-start; gap: 8px; font-size: 13px; color: #17191c; cursor: pointer; padding: 4px 2px;"><input type="checkbox" data-mfq="' + q.id + '"' + (mf.quotes.indexOf(q.id) >= 0 ? ' checked' : '') + ' style="margin: 3px 0 0; width: 16px; height: 16px; accent-color: #f97316;"><span><b>' + esc(q.n) + '</b> · ' + esc(q.st) + ' · ' + esc(q.total) + '</span></label>'; }).join('') + '</fieldset>' : '')
                + '<div style="display: flex; flex-direction: column; gap: 4px;"><label for="lwe-files" style="' + MLBL + '">Adjuntar archivos</label><input id="lwe-files" type="file" multiple data-lvi-mailfiles accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.zip" style="font: 400 13px Inter, sans-serif;"><p style="margin: 0; font-size: 11.5px; color: #6b7280;">Máximo 3 archivos de 10 MB (PDF, Word, Excel, imágenes o ZIP).</p>'
                + (mf.files.length > 3 ? '<p role="alert" style="margin: 0; font-size: 12px; font-weight: 600; color: #b91c1c;">Máximo 3 archivos.</p>' : '') + (e.files ? '<p role="alert" style="margin: 0; font-size: 12px; font-weight: 600; color: #b91c1c;">' + esc(e.files) + '</p>' : '')
                + '<ul aria-label="Archivos seleccionados" style="list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px;">' + mf.files.map(function (f, i) { return '<li style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 8px; border: 1px solid #e5e7eb; border-radius: 8px; font-size: 12px;">' + esc(f.name) + '<button type="button" data-a="mailFileDel" data-v="' + i + '" aria-label="Quitar ' + esc(f.name) + '" style="border: 0; background: transparent; color: #6b7280; cursor: pointer; font-size: 14px; line-height: 1; padding: 0;">×</button></li>'; }).join('') + '</ul></div>'
                + '<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 0 14px; margin-top: 4px; border-top: 1px solid #eef0f2; position: sticky; bottom: 0; background: #ffffff;">'
                + (M.task ? '<label style="display: flex; align-items: flex-start; gap: 8px; font-size: 13px; color: #17191c; cursor: pointer;"><input type="checkbox" data-mfc' + (mf.closeTask ? ' checked' : '') + ' style="margin: 3px 0 0; width: 16px; height: 16px; accent-color: #f97316;"><span>Marcar la tarea «' + esc(M.task.title) + '» como completada al enviar</span></label>' : '')
                + '<button type="submit" style="margin-left: auto; height: 38px; padding: 0 18px; border: 1px solid #ff6213; border-radius: 8px; background: #ff6213; color: #ffffff; font: 700 13.5px Inter, sans-serif; cursor: pointer;">Enviar correo</button></div></form>';
        }
        h += '</div></div></div>';
        return overlay(h, 'rgba(15, 18, 24, .55)');
    }

    function taskModal(L) {
        var tk = S.tk;
        var sel = 'height: 36px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 8px; font: 400 13.5px Inter, sans-serif; color: #17191c; background: #ffffff;';
        var lb = 'display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; color: #374151;';
        return overlay('<form role="dialog" aria-modal="true" aria-labelledby="tk-t" data-lvi-form="task" style="position: relative; width: 560px; max-width: 100%; background: #ffffff; border-radius: 16px; box-shadow: 0 24px 60px rgba(0,0,0,.22); display: flex; flex-direction: column; overflow: hidden;">'
            + '<header style="padding: 16px 20px; border-bottom: 1px solid #eef0f2; display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;"><div><span style="display: block; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #c2410c;">Lead · ' + esc(L.name) + '</span><h2 id="tk-t" style="margin: 2px 0 0; font-size: 18px; font-weight: 800; color: #17191c;">Nueva tarea del lead</h2></div>'
            + '<button type="button" data-a="closeModal" aria-label="Cerrar" class="lw-x" style="' + XBTN + '">×</button></header>'
            + '<div style="padding: 16px 20px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px;">'
            + '<label style="grid-column: 1 / -1; ' + lb + '">Tarea <span aria-hidden="true" style="color: #dc2626;">*</span><input class="lw-f" name="title" aria-required="true" maxlength="255" value="' + esc(tk.title) + '" aria-invalid="' + !!tk.err + '" style="height: 36px; border: 1px solid ' + (tk.err ? '#dc2626' : '#d4d7dc') + '; border-radius: 8px; padding: 0 10px; font: 400 13.5px Inter, sans-serif; color: #17191c;">' + (tk.err ? '<span role="alert" style="font-size: 12px; font-weight: 600; color: #b91c1c;">' + esc(tk.err) + '</span>' : '') + '</label>'
            + '<div style="grid-column: 1 / -1; ' + lb + '">Relacionado con<span style="height: 36px; display: flex; align-items: center; border: 1px solid #e6e8eb; border-radius: 8px; padding: 0 10px; font: 400 13.5px Inter, sans-serif; color: #6b7280; background: #f8f9fa;">Lead ' + esc(L.name) + '</span></div>'
            + '<label style="' + lb + '">Tipo<select data-f4-select class="lw-f" name="type" style="' + sel + '"><option value="">Selecciona...</option>' + TASK_TYPES.map(function (t) { return '<option value="' + t[0] + '"' + (tk.type === t[0] ? ' selected' : '') + '>' + t[1] + '</option>'; }).join('') + '</select></label>'
            + '<label style="' + lb + '">Responsable<select data-f4-select class="lw-f" name="assigned_to" style="' + sel + '"><option value="">Selecciona...</option>' + (D.users || []).map(function (u) { return '<option value="' + u.id + '"' + (String(u.id) === String(tk.who) ? ' selected' : '') + '>' + esc(u.name) + '</option>'; }).join('') + '</select></label>'
            // Vence: fecha con el calendario SAP compartido (DD/MM/AAAA, F4) + hora 24 h; se envían juntas como due_at.
            + '<div style="' + lb + '">Vence (fecha y hora, 24 h)<span style="display: flex; gap: 6px; align-items: flex-start;">'
            + '<span style="flex: 1 1 auto; min-width: 0;"><input class="lw-f" data-sap-date data-title="Vence" name="due_date" value="' + esc(String(tk.due || '').slice(0, 10)) + '" style="height: 36px; width: 100%; box-sizing: border-box; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 8px; font: 400 13.5px Inter, sans-serif; color: #17191c;"></span>'
            + '<input class="lw-f" name="due_time" aria-label="Hora (HH:MM, 24 h)" title="Hora · HH:MM, 24 h" placeholder="HH:MM" maxlength="5" inputmode="numeric" autocomplete="off" value="' + esc(String(tk.due || '').slice(11, 16)) + '" style="flex: 0 0 76px; height: 36px; box-sizing: border-box; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 8px; font: 400 13.5px Inter, sans-serif; color: #17191c; text-align: center;">'
            + '</span></div>'
            // Estado: Abierto / Pendiente / En Proceso (InboxController::task lo aplica a la tarea recién creada).
            + '<label style="' + lb + '">Estado<select data-f4-select class="lw-f" name="status" style="' + sel + '">' + TASK_STATUS.map(function (t) { return '<option value="' + t[0] + '"' + ((tk.status || 'open') === t[0] ? ' selected' : '') + '>' + t[1] + '</option>'; }).join('') + '</select></label>'
            + '<label style="grid-column: 1 / -1; ' + lb + '">Descripción<textarea class="lw-f" name="description" rows="3" style="border: 1px solid #d4d7dc; border-radius: 8px; padding: 8px 10px; font: 400 13.5px Inter, sans-serif; color: #17191c; resize: vertical;">' + esc(tk.desc) + '</textarea></label></div>'
            + '<footer style="padding: 12px 20px 16px; display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid #eef0f2;"><button type="button" data-a="closeModal" style="height: 36px; padding: 0 14px; border: 1px solid #d4d7dc; border-radius: 8px; background: #ffffff; color: #374151; font: 600 13px Inter, sans-serif; cursor: pointer;">Cancelar</button>'
            + '<button type="submit" style="height: 36px; padding: 0 16px; border: 1px solid #ff6213; border-radius: 8px; background: #ff6213; color: #ffffff; font: 700 13px Inter, sans-serif; cursor: pointer;">Guardar tarea</button></footer></form>');
    }

    function custModal(L) {
        var cu = S.cu;
        var lb = 'display: flex; flex-direction: column; gap: 4px; font-size: 12px; font-weight: 600; color: #374151;';
        return overlay('<form role="dialog" aria-modal="true" aria-labelledby="lcm-t" data-lvi-form="cust" style="position: relative; width: 560px; max-width: 100%; background: #ffffff; border-radius: 16px; box-shadow: 0 24px 60px rgba(0,0,0,.22); display: flex; flex-direction: column; overflow: hidden;">'
            + '<header style="padding: 16px 20px; border-bottom: 1px solid #eef0f2; display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;"><div><span style="display: block; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #c2410c;">Lead · ' + esc(L.name) + '</span><h2 id="lcm-t" style="margin: 2px 0 0; font-size: 18px; font-weight: 800; color: #17191c;">Agregar como cliente</h2></div>'
            + '<button type="button" data-a="closeModal" aria-label="Cerrar" class="lw-x" style="' + XBTN + '">×</button></header>'
            + '<div style="padding: 16px 20px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px;">'
            + [['full_name', 'Nombre completo', ''], ['company', 'Empresa', 'Razón social o nombre comercial'], ['email', 'Correo', 'correo@empresa.com'], ['phone', 'Teléfono', '449 123 4567'], ['rfc', 'RFC', 'XAXX010101000'], ['website', 'Sitio web', 'www.empresa.com']].map(function (f) {
                return '<label style="' + lb + '">' + f[1] + '<input class="lw-f" name="' + f[0] + '" value="' + esc(cu[f[0]] || '') + '" placeholder="' + esc(f[2]) + '" style="height: 36px; border: 1px solid #d4d7dc; border-radius: 8px; padding: 0 10px; font: 400 13.5px Inter, sans-serif; color: #17191c;"></label>';
            }).join('')
            + (S.custErr ? '<span role="alert" style="grid-column: 1 / -1; font-size: 12px; font-weight: 600; color: #b91c1c;">' + esc(S.custErr) + '</span>' : '') + '</div>'
            + '<footer style="padding: 12px 20px 16px; display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid #eef0f2;"><button type="button" data-a="closeModal" style="height: 36px; padding: 0 14px; border: 1px solid #d4d7dc; border-radius: 8px; background: #ffffff; color: #374151; font: 600 13px Inter, sans-serif; cursor: pointer;">Cancelar</button>'
            + '<button type="submit" style="height: 36px; padding: 0 16px; border: 1px solid #ff6213; border-radius: 8px; background: #ff6213; color: #ffffff; font: 700 13px Inter, sans-serif; cursor: pointer;">Agregar cliente</button></footer></form>');
    }

    function openModal(name) { S.modal = name; renderModal(); }
    function closeModal() { S.modal = ''; renderModal(); }

    function tomorrow10() {
        var d = new Date(); d.setDate(d.getDate() + 1);
        var p = function (n) { return String(n).padStart(2, '0'); };
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T10:00';
    }
    function openMail() {
        var L = D.selected;
        if (!L) return;
        if (!L.email) { say('warn', 'Este lead no tiene correo · agrégalo en «Editar contacto»'); return; }
        S.mf = { to: L.mail.to || L.email, cc: '', ccOn: false, tpl: '', tplMsg: '', subj: L.mail.subject || '', body: '', quotes: [], files: [], closeTask: true, errs: {} };
        openModal('mail');
        var sum = $('[data-lvi-sum]');
        if (sum) sum.scrollTop = sum.scrollHeight;
    }

    // ── posiciones (barra estándar) y cambios sin guardar ───────────────
    function positions() {
        if (!SAP.stb || !SAP.stb.setPositions) return;
        var rows = D.rows || [];
        var i = -1;
        rows.forEach(function (r, k) { if (r.id === S.sel) i = k; });
        SAP.stb.setPositions(i < 0 ? null : {
            unit: 'lead', cur: i + 1, total: rows.length, head: rows.length + ' en la lista',
            title: 'Lead ' + (i + 1) + ' de ' + rows.length + ' en la lista de la izquierda', prevTip: 'Lead anterior de la lista', nextTip: 'Lead siguiente de la lista',
            items: rows.map(function (r, k) { return { n: k + 1, t: r.name }; }),
            go: function (n) { var r = rows[n - 1]; if (r) pick(r.id); }
        });
    }
    function dirty() {
        if (SAP.dirty && SAP.dirty.set) SAP.dirty.set(!!(S.waText.trim() || S.notaText.trim() || S.noteDraft.trim()));
    }

    function pick(id) {
        if (id === S.sel) return;
        S.sel = id;
        S.reset();
        S.tpls = null;
        renderRows();
        load({ lead: id });
    }

    // ── eventos ─────────────────────────────────────────────────────────
    function filter(k, v) {
        S.f[k] = v;
        load(S.sel ? { lead: S.sel } : null);
    }

    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-a]');
        if (S.attMenu && !e.target.closest('[data-lvi-attmenu]') && !(b && b.getAttribute('data-a') === 'attach')) { S.attMenu = ''; var am = $('[data-lvi-attmenu]'); if (am) am.remove(); }
        var barBtn = e.target.closest('[data-lvi-act]');
        if (barBtn && !barBtn.disabled) return barAction(barBtn.getAttribute('data-lvi-act'));
        if (e.target.closest('[data-lvi-funnel]') && U.funnel) { navigate(U.funnel); return; }
        if (e.target.closest('[data-lvi-new-cancel]')) { toggleNew(false); return; }
        if (!b || b.disabled) return;
        var a = b.getAttribute('data-a');
        var v = b.getAttribute('data-v');
        var L = D.selected;
        switch (a) {
            case 'tile': filter('source', v); break;
            case 'chip': filter('chip', v); break;
            case 'pick': pick(Number(v)); break;
            case 'ctab':
                if (v === 'correo') { openMail(); return; }
                S.ctab = v; S.emojiOpen = false; renderComposer(); break;
            case 'doWa':
                if (L && L.wa && L.wa.ready) { S.ctab = 'whatsapp'; renderComposer(); var ta = $('[data-lvi-in="waText"]'); if (ta) ta.focus(); say('note', 'Escribe el WhatsApp en el compositor de abajo'); }
                else if (L && L.waDigits) window.open('https://wa.me/' + L.waDigits, '_blank', 'noopener');
                break;
            case 'openMail': openMail(); break;
            case 'askClose': openModal('close'); break;
            case 'confirmClose':
                closeModal();
                act('close', {}, 'Conversación cerrada · está en el filtro «Cerradas»', function () { act('reopen', {}, 'Conversación reabierta · vuelve a la bandeja'); });
                break;
            case 'reopen': act('reopen', {}, 'Conversación reabierta · vuelve a la bandeja'); break;
            case 'stage': changeStage(Number(v)); break;
            case 'take': assign(C.user.id, 'Tomaste el lead ' + L.name); break;
            case 'waMode': S.waMode = v; renderComposer(); break;
            case 'quick': S.waText = (L.quick[Number(v)] || {}).text || ''; renderComposer(); focusEnd('waText'); dirty(); break;
            case 'emoji': S.emojiOpen = !S.emojiOpen; renderComposer(); break;
            case 'emojiPick': S.waText += v; S.emojiOpen = false; renderComposer(); focusEnd('waText'); dirty(); break;
            case 'attach':
                if (!L.wa.quotes) { pickWaFile(); break; }
                S.attMenu = S.attMenu ? '' : 'main'; S.emojiOpen = false; renderComposer(); break;
            case 'attFile': S.attMenu = ''; renderComposer(); pickWaFile(); break;
            case 'attQuotes': S.attMenu = 'quotes'; renderComposer(); break;
            case 'attBack': S.attMenu = 'main'; renderComposer(); break;
            case 'attQuote':
                S.waQuote = (L.wa.quotes || []).filter(function (q) { return q.id === Number(v); })[0] || null;
                S.waFile = null; S.waThumb = ''; S.attMenu = ''; renderComposer(); focusEnd('waText'); break;
            case 'clearFile': S.waFile = null; S.waThumb = ''; S.waQuote = null; renderComposer(); break;
            case 'more': moreMessages(); break;
            case 'mailDeal': mailDeal(b.getAttribute('data-url'), b.getAttribute('data-email')); break;
            case 'tagF4': tagF4(); break;
            case 'tagDel': tagDel(v, b.getAttribute('data-n')); break;
            case 'openCust': S.cu = Object.assign({}, L.custDraft); S.custErr = ''; openModal('cust'); break;
            case 'openTask': S.tk = { title: '', type: '', who: L.assignee || C.user.id, due: tomorrow10(), desc: '', err: '' }; openModal('task'); break;
            case 'unlink': unlink(b.getAttribute('data-deal'), b.getAttribute('data-quote'), b.getAttribute('data-n'), b.getAttribute('data-folio')); break;
            case 'newQuote': S.quoteUrl = b.getAttribute('data-url'); openModal('quote'); break;
            case 'follow': follow(b.getAttribute('data-url'), b.getAttribute('data-n')); break;
            case 'closeModal': closeModal(); break;
            case 'showCc': syncMail(); S.mf.ccOn = true; renderModal(); break;
            case 'mailQuick': syncMail(); var k = L.mailQuick[Number(v)]; if (k) { S.mf.body = (S.mf.body ? S.mf.body + '\n\n' : '') + k.text; renderModal(); } break;
            case 'mailFileDel': syncMail(); S.mf.files.splice(Number(v), 1); renderModal(); break;
            case 'sumToggle': var cl = b.querySelector('[data-clamp]'); if (cl) cl.style.webkitLineClamp = cl.style.webkitLineClamp === '99' ? '6' : '99'; break;
        }
    });

    root.addEventListener('toggle', function (e) {
        var d = e.target;
        if (!d || d.tagName !== 'DETAILS') return;
        if (d.hasAttribute('data-sec')) openSecs[d.getAttribute('data-sec')] = d.open;
        if (d.hasAttribute('data-lvi-edit')) S.editOpen = d.open;
        if (d.hasAttribute('data-lvi-newdeal')) S.newDealOpen = d.open;
    }, true);

    root.addEventListener('input', function (e) {
        var t = e.target;
        var k = t.getAttribute('data-lvi-in');
        if (k) {
            S[k] = t.value;
            if (k === 'waText') {
                var q = $('[data-lvi-quick]');
                if (q && (t.value.indexOf('/') === 0 || q.style.outline !== 'none')) { var tmp = document.createElement('div'); tmp.innerHTML = quickRowHtml(); q.replaceWith(tmp.firstChild); }
            }
            dirty();
            return;
        }
        if (t.hasAttribute('data-lvi-param')) {
            S.tplParams[Number(t.getAttribute('data-lvi-param'))] = t.value;
            var prev = $('[data-lvi-tplprev]');
            var tObj = (S.tpls || []).filter(function (x) { return x.name === S.tpl; })[0];
            if (prev && tObj) prev.textContent = tplPreview(tObj.body || tObj.text || '');
            return;
        }
        if (t.closest('[data-lvi-form="contact"]')) { S.ce = S.ce || Object.assign({}, D.selected.contact); S.ce[t.name] = t.value; return; }
        if (t.closest('[data-lvi-form="deal"]')) { S.nd[t.name] = t.value; return; }
    });

    root.addEventListener('change', function (e) {
        var t = e.target;
        var a = t.getAttribute('data-a');
        if (a === 'tagFilter') { filter('tag', t.value); return; }
        if (a === 'stageSel') { changeStage(Number(t.value)); return; }
        if (a === 'assignSel') { var u = (D.users || []).filter(function (x) { return String(x.id) === t.value; })[0]; assign(t.value || null, t.value ? 'Responsable: ' + (u ? u.name : '') : 'Lead sin responsable'); return; }
        if (a === 'tpl') {
            S.tpl = t.value;
            var tObj = (S.tpls || []).filter(function (x) { return x.name === S.tpl; })[0];
            S.tplParams = ((tObj && tObj.params) || []).map(function (label, i) { return i === 0 && /nombre/i.test(label) ? D.selected.wa.firstName : ''; });
            renderComposer();
            return;
        }
        if (a === 'mailTpl') { syncMail(); mailTemplate(t.value); return; }
        if (t.hasAttribute('data-lvi-mailfiles')) { syncMail(); S.mf.files = S.mf.files.concat(Array.prototype.slice.call(t.files || [])).slice(0, 4); renderModal(); return; }
        if (t.hasAttribute('data-mfq')) { syncMail(); var id = Number(t.getAttribute('data-mfq')); S.mf.quotes = t.checked ? S.mf.quotes.concat([id]) : S.mf.quotes.filter(function (x) { return x !== id; }); return; }
        if (t.hasAttribute('data-mfc')) { S.mf.closeTask = t.checked; return; }
    });

    // ── archivo de WhatsApp: clip, Ctrl+V y arrastrar ───────────────────
    // El compositor se vuelve a pintar con el refresco en vivo: el selector de archivos vive fuera de él
    // (si no, al refrescarse con la ventana de archivos abierta se perdía lo elegido).
    var MAX_WA_FILE = 16 * 1024 * 1024;
    var waPicker = null;
    function canAttach() {
        var wa = D.selected && D.selected.wa;
        return !!(wa && wa.ready && wa.isQr && CAN.edit && S.ctab === 'whatsapp');
    }
    function setWaFile(file) {
        if (!file) return;
        if (file.size > MAX_WA_FILE) { say('bad', 'WhatsApp permite archivos de hasta 16 MB.'); return; }
        if (!file.name || file.name === 'image.png') {
            // Captura pegada: todas llegan como «image.png».
            var d = new Date(), p = function (n) { return String(n).padStart(2, '0'); };
            var ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
            file = new File([file], 'imagen-' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds()) + '.' + ext, { type: file.type });
        }
        S.waFile = file;
        S.waQuote = null;
        S.attMenu = '';
        S.waThumb = '';
        renderComposer();
        focusEnd('waText');
        dirty();
        if (/^image\/(png|jpe?g|gif|webp)$/.test(file.type)) {
            // data: y no blob:, que la CSP del panel no permite en img-src.
            var rd = new FileReader();
            rd.onload = function () {
                if (S.waFile !== file) return;
                S.waThumb = rd.result;
                renderComposer();
                focusEnd('waText');
            };
            rd.readAsDataURL(file);
        }
    }
    function pickWaFile() {
        if (waPicker) waPicker.remove();
        var lead = S.sel;
        var inp = waPicker = document.createElement('input');
        inp.type = 'file';
        inp.hidden = true;
        inp.setAttribute('data-lvi-wafile', '');
        inp.accept = 'image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.dwg';
        inp.addEventListener('change', function () {
            var f = inp.files && inp.files[0];
            inp.remove();
            if (waPicker === inp) waPicker = null;
            if (f && S.sel === lead) setWaFile(f);
        });
        document.body.appendChild(inp);
        inp.click();
    }
    root.addEventListener('paste', function (e) {
        if (!e.target.closest || !e.target.closest('[data-lvi-composer]') || S.ctab !== 'whatsapp' || !e.clipboardData) return;
        var it = Array.prototype.filter.call(e.clipboardData.items || [], function (i) { return i.kind === 'file'; })[0];
        var hasText = Array.prototype.indexOf.call(e.clipboardData.types || [], 'text/plain') >= 0;
        if (!it || hasText) return; // texto (o celdas de Excel, que traen texto e imagen): se pega como siempre
        e.preventDefault();
        if (!canAttach()) { say('warn', 'Los archivos solo se pueden enviar por WhatsApp QR.'); return; }
        setWaFile(it.getAsFile());
    });
    ['dragover', 'drop'].forEach(function (type) {
        root.addEventListener(type, function (e) {
            if (!e.target.closest || !e.target.closest('[data-lvi-conv]') || !e.dataTransfer) return;
            if (Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') < 0) return;
            e.preventDefault(); // sin esto el navegador abre el archivo y se pierde el chat
            if (type !== 'drop') return;
            if (!canAttach()) { say('warn', 'Los archivos solo se pueden enviar por WhatsApp QR, en la pestaña WhatsApp.'); return; }
            setWaFile(e.dataTransfer.files[0]);
        });
    });

    root.addEventListener('keydown', function (e) {
        var t = e.target;
        if (t.hasAttribute && t.hasAttribute('data-lvi-tagin') && (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown'))) { e.preventDefault(); tagF4(); return; }
        if (t.hasAttribute && t.hasAttribute('data-lvi-tagin') && e.key === 'Enter') { e.preventDefault(); tagAdd(t.value.trim()); return; }
        if (e.key === 'Escape') {
            if (S.attMenu) { S.attMenu = ''; renderComposer(); return; }
            if (S.emojiOpen) { S.emojiOpen = false; renderComposer(); return; }
            if (S.modal) { closeModal(); return; }
            var nf = $('[data-lvi-new]'); if (nf && !nf.hidden) toggleNew(false);
        }
    });

    root.addEventListener('submit', function (e) {
        var form = e.target;
        e.preventDefault();
        if (form.hasAttribute('data-lvi-search')) { filter('q', form.q.value.trim()); return; }
        if (form.hasAttribute('data-lvi-new')) { submitNew(form); return; }
        var kind = form.getAttribute('data-lvi-form');
        var L = D.selected;
        if (!L || S.busy) return;
        if (kind === 'wa') sendWa();
        else if (kind === 'nota') {
            var t = S.notaText.trim();
            if (!t) { say('warn', 'Escribe la nota antes de guardarla'); return; }
            act('note', { body: t }, 'Nota interna guardada · solo la ve el equipo').then(function (r) { if (r && r.ok) { S.notaText = ''; renderComposer(); dirty(); } });
        } else if (kind === 'note') {
            var n = S.noteDraft.trim();
            if (!n) { say('warn', 'Escribe la nota antes de guardarla'); return; }
            act('note', { body: n }, 'Nota guardada').then(function (r) { if (r && r.ok) { S.noteDraft = ''; renderInfo(); dirty(); } });
        } else if (kind === 'contact') {
            var fd = Object.fromEntries(new FormData(form).entries());
            act('contact', fd, 'Datos de contacto guardados').then(function (r) { if (r && r.ok) { S.ce = null; S.editOpen = false; renderInfo(); } });
        } else if (kind === 'deal') {
            var d = Object.fromEntries(new FormData(form).entries());
            d.amount = String(d.amount || '').replace(/[,\s$]/g, '');
            if (!d.amount) delete d.amount;
            act('deal', d).then(function (r) { if (r && r.ok) { S.nd = { name: '', amount: '', currency: 'MXN' }; S.newDealOpen = false; renderInfo(); } });
        } else if (kind === 'task') submitTask(form);
        else if (kind === 'cust') submitCust(form);
        else if (kind === 'mail') sendMail();
    });

    function focusEnd(k) {
        var ta = $('[data-lvi-in="' + k + '"]');
        if (ta) { ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length); }
    }

    /* En la ventana de Directorios la bandeja navega dentro de la ventana; en la Ficha del lead del Embudo sale a pantalla completa. */
    function leavesFrame() {
        if (!C.embed || window.top === window.self) return false;
        try { return !window.frameElement.hasAttribute('data-sap-embed-frame'); } catch (e) { return true; }
    }
    function navigate(url) {
        if (SAP.dirty && SAP.dirty.get && SAP.dirty.get() && SAP.confirmLeave) {
            SAP.confirmLeave({}).then(function (go) { if (go) { SAP.dirty.set(false); window.location.href = url; } });
            return;
        }
        if (leavesFrame()) window.top.location.href = url; else window.location.href = url;
    }

    function barAction(id) {
        var L = D.selected;
        if (id === 'new') {
            if (U.create) navigate(U.create);
            else toggleNew();
        } else if (id === 'full' && L) navigate(idUrl(U.show, L.id));
        else if (id === 'replies' && U.replies) navigate(U.replies);
        else if (id === 'dark') {
            dark = !dark;
            try { window.localStorage.setItem(THEME_KEY, dark ? 'dark' : 'light'); } catch (e) { /* nada */ }
            root.classList.toggle('lw-dark', dark);
            renderBar();
            say('note', dark ? 'Modo oscuro · se recuerda en este navegador' : 'Modo claro');
        }
    }

    function toggleNew(force) {
        var f = $('[data-lvi-new]');
        var show = force == null ? f.hidden : force;
        f.hidden = !show;
        if (show) { var err = $('[data-lvi-new-err]'); err.hidden = true; f.reset(); f.name.focus(); }
    }
    function submitNew(form) {
        var fd = Object.fromEntries(new FormData(form).entries());
        var err = $('[data-lvi-new-err]');
        if (!fd.phone.trim() && !fd.email.trim()) { err.textContent = 'Captura al menos un teléfono o un correo.'; err.hidden = false; return; }
        post(U.store, fd, { follow: false }).then(function (res) {
            if (!res) return;
            if (!res.ok) { err.textContent = errText(res); err.hidden = false; return; }
            toggleNew(false);
            var nm = fd.name.trim() || fd.email.trim() || fd.phone.trim();
            if (res.data.box && res.data.box !== C.box) {
                say('ok', 'Lead registrado: ' + nm + ' · está en el ' + (res.data.box === 'correo' ? 'Inbox de correo' : 'Inbox de entrada'));
                return;
            }
            S.f = { source: '', chip: '', q: '', tag: '' };
            say('ok', 'Lead registrado: ' + nm);
            S.sel = res.data.lead || null;
            S.reset();
            load(res.data.lead ? { lead: res.data.lead } : null);
        });
    }

    function changeStage(id) {
        var L = D.selected;
        if (!L || id === L.stageId) return;
        var prev = L.stageId;
        var st = (L.stages || []).filter(function (s) { return s.id === id; })[0] || {};
        var undo = prev ? function () { act('stage', { pipeline_stage_id: prev }, 'Se deshizo el cambio de etapa'); } : null;
        act('stage', { pipeline_stage_id: id }, (st.lost ? L.name + ' marcado como ' + st.name : 'Etapa: ' + st.name + ' · también se movió su tarjeta en el Embudo de Venta'), undo);
    }
    function assign(userId, msg) {
        var L = D.selected;
        var prev = L.assignee || null;
        act('assign', { assigned_to: userId || null }, msg, function () { act('assign', { assigned_to: prev }, 'Se deshizo el cambio de responsable'); });
    }
    function tagAdd(name) {
        var L = D.selected;
        if (!name || !L) return;
        if ((L.tags || []).some(function (t) { return t.name.toLowerCase() === name.toLowerCase(); })) { S.tagDraft = ''; renderInfo(); return; }
        post(idUrl(U.tagsAdd, L.id), { name: name }).then(function (res) {
            if (res && res.ok) { S.tagDraft = ''; say('ok', 'Etiqueta «' + name + '» agregada'); load({ lead: L.id, keepDrafts: true }); }
        });
    }
    /* Lupa de Etiquetas: marcadas = las del lead. Al aplicar se agregan las nuevas y se quitan las desmarcadas. */
    function tagF4() {
        var L = D.selected;
        if (!L || !CAN.edit || !SAP.f4) return;
        var had = (L.tags || []).map(function (g) { return { id: String(g.id), name: g.name }; });
        SAP.f4.open({
            title: 'Etiquetas de ' + L.name,
            url: U.tagsF4 || null,
            data: U.tagsF4 ? null : { columns: [{ key: 'name', label: 'Etiqueta' }], rows: (D.tagOptions || []).map(function (o) { return { id: String(o.id), label: o.name, name: o.name }; }) },
            multi: true,
            selected: had.map(function (g) { return g.id; }),
            createLabel: 'Crear etiqueta',
            createTip: 'Crea la etiqueta con el texto buscado y la pone al lead.',
            onCreate: function (q) {
                q = String(q || '').trim();
                if (q) { tagAdd(q); return; }
                var inp = $('[data-lvi-tagin]');
                if (inp) inp.focus();
                say('info', 'Escribe el nombre de la etiqueta nueva y presiona Enter');
            },
            onSelect: function (rows) {
                var now = rows.map(function (r) { return String(r.id); });
                var add = rows.filter(function (r) { return !had.some(function (g) { return g.id === String(r.id); }); });
                var del = had.filter(function (g) { return now.indexOf(g.id) < 0; });
                if (!add.length && !del.length) return;
                var ok = 0;
                var steps = add.map(function (r) { return function () { return post(idUrl(U.tagsAdd, L.id), { tag_id: Number(r.id) }); }; })
                    .concat(del.map(function (g) { return function () { return post(idUrl(U.tagsDel, L.id).replace('__TAG__', g.id), {}, { method: 'DELETE' }); }; }));
                steps.reduce(function (p, fn) { return p.then(fn).then(function (res) { if (res && res.ok) ok++; }); }, Promise.resolve()).then(function () {
                    if (ok === steps.length) {
                        say('ok', [add.length ? add.length + (add.length === 1 ? ' etiqueta agregada' : ' etiquetas agregadas') : '', del.length ? del.length + (del.length === 1 ? ' quitada' : ' quitadas') : ''].filter(Boolean).join(' · '));
                    }
                    if (D.selected && D.selected.id === L.id) load({ lead: L.id, keepDrafts: true });
                });
            }
        });
    }
    function tagDel(id, name) {
        var L = D.selected;
        post(idUrl(U.tagsDel, L.id).replace('__TAG__', id), {}, { method: 'DELETE' }).then(function (res) {
            if (res && res.ok) {
                say('warn', 'Etiqueta «' + name + '» quitada', function () { tagAdd(name); });
                load({ lead: L.id, keepDrafts: true });
            }
        });
    }
    function unlink(dealId, quoteId, n, folio) {
        var L = D.selected;
        var go = function () {
            post(idUrl(U.unlink, L.id).replace('__DEAL__', dealId).replace('__QUOTE__', quoteId), {}, { method: 'DELETE' }).then(function (res) {
                if (res && res.ok) { say('warn', n + ' quitada del negocio ' + folio); load({ lead: L.id, keepDrafts: true }); }
            });
        };
        if (SAP.confirm) SAP.confirm({ title: 'Quitar cotización', message: '¿Quitar ' + n + ' del negocio ' + folio + '? El monto se vuelve a tomar de la cotización más reciente.', confirmLabel: 'Quitar' }).then(function (ok) { if (ok) go(); });
        else go();
    }
    function follow(url, n) {
        var L = D.selected;
        post(url, {}).then(function (res) {
            if (res && res.ok) { say('ok', (res.data && res.data.message) || n + ' en seguimiento'); load({ lead: L.id, keepDrafts: true }); }
        });
    }
    function mailDeal(url, emailId) {
        // Crear negocio desde un correo: la acción clásica abre el negocio creado (o avisa si falta el cliente).
        var f = document.createElement('form');
        f.method = 'POST'; f.action = url; f.style.display = 'none';
        f.innerHTML = '<input type="hidden" name="_token" value="' + esc(csrf()) + '">' + (emailId ? '<input type="hidden" name="email_id" value="' + esc(emailId) + '">' : '') + (C.embed ? '<input type="hidden" name="embed" value="1">' : '');
        document.body.appendChild(f);
        f.submit();
    }
    function moreMessages() {
        // «Ver mensajes anteriores»: la bandeja clásica los carga con ?wa=todo.
        var L = D.selected;
        var p = query({ lead: L.id });
        p.set('wa', 'todo');
        SAP.fetchJson(U.data + '?' + p.toString()).then(function (res) { if (res.ok) { D = res.data; renderThread(); } });
    }

    function sendWa() {
        var L = D.selected;
        var wa = L.wa || {};
        var winOpen = wa.windowOpen;
        var mode = !wa.templates ? 'text' : (!winOpen ? 'template' : (S.waMode || 'text'));
        var fd = new FormData();
        fd.append('type', mode);
        if (mode === 'template') {
            if (!S.tpl) { say('bad', 'Elige una plantilla aprobada antes de enviar'); return; }
            var tObj = (S.tpls || []).filter(function (x) { return x.name === S.tpl; })[0] || {};
            fd.append('template_name', S.tpl);
            fd.append('language', tObj.language || 'es_MX');
            (S.tplParams || []).forEach(function (p) { fd.append('params[]', p || ''); });
        } else {
            var t = S.waText.trim();
            if ((!t && !S.waFile && !S.waQuote) || t.indexOf('/') === 0) { say('warn', t ? 'Elige una respuesta rápida o escribe el mensaje' : 'Escribe el mensaje antes de enviar'); return; }
            if (t) fd.append('text', t);
            if (S.waFile) fd.append('file', S.waFile);
            else if (S.waQuote) fd.append('quote_id', S.waQuote.id);
        }
        act('whatsapp', fd, null).then(function (r) {
            if (r && r.ok) { S.waText = ''; S.waFile = null; S.waThumb = ''; S.waQuote = null; S.attMenu = ''; S.emojiOpen = false; S.tpl = ''; S.tplParams = []; renderComposer(); dirty(); }
        });
    }

    function syncMail() {
        var host = $('[data-lvi-modal]');
        if (!S.mf || !host) return;
        $$('[data-mf]', host).forEach(function (i) { S.mf[i.getAttribute('data-mf')] = i.value; });
    }
    function mailTemplate(id) {
        var L = D.selected;
        if (!id) { S.mf.tpl = ''; S.mf.tplMsg = ''; renderModal(); return; }
        SAP.fetchJson(idUrl(U.mailTpl, L.id).replace('__TPL__', id)).then(function (res) {
            if (!res.ok) { say('bad', errText(res)); return; }
            var o = ((L.mail || {}).templates || []).filter(function (x) { return String(x.v) === String(id); })[0] || {};
            S.mf.tpl = id;
            S.mf.subj = res.data.subject || S.mf.subj;
            S.mf.body = res.data.body || '';
            S.mf.tplMsg = 'Plantilla «' + (o.t || '') + '» aplicada: revisa asunto y mensaje.';
            renderModal();
        });
    }
    function sendMail() {
        syncMail();
        var mf = S.mf;
        var errs = {};
        if (!mf.to.trim()) errs.to = 'Escribe el correo del destinatario.'; else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mf.to.trim())) errs.to = 'El correo no es válido.';
        if (!mf.subj.trim()) errs.subj = 'Escribe el asunto.';
        if (!mf.body.trim()) errs.body = 'Escribe el mensaje.';
        if (mf.files.length > 3) errs.files = 'Máximo 3 archivos.';
        mf.errs = errs;
        if (Object.keys(errs).length) { renderModal(); say('bad', 'No se envió: revisa los campos marcados'); return; }
        var fd = new FormData();
        fd.append('to', mf.to.trim());
        if (mf.ccOn && mf.cc.trim()) fd.append('cc', mf.cc.trim());
        fd.append('subject', mf.subj.trim());
        fd.append('body', mf.body);
        mf.quotes.forEach(function (id) { fd.append('quote_ids[]', id); });
        mf.files.forEach(function (f) { fd.append('files[]', f); });
        if ((D.selected.mail || {}).task) fd.append('close_task', mf.closeTask ? '1' : '0');
        act('email', fd, null).then(function (r) {
            if (!r) return;
            if (r.ok) { S.mf = null; closeModal(); return; }
            var d = r.data || {};
            if (d.errors) {
                var map = { to: 'to', cc: 'cc', subject: 'subj', body: 'body', files: 'files' };
                Object.keys(d.errors).forEach(function (k) { var key = map[k.split('.')[0]]; if (key) mf.errs[key] = [].concat(d.errors[k])[0]; });
                renderModal();
            }
        });
    }
    function submitTask(form) {
        var fd = Object.fromEntries(new FormData(form).entries());
        // Fecha (aaaa-mm-dd del calendario SAP) + hora HH:MM → due_at «aaaa-mm-ddTHH:MM», como antes.
        var dueTime = String(fd.due_time || '').trim().replace(/^(\d{1,2})(\d{2})$/, '$1:$2');
        var tm = /^(\d{1,2}):(\d{2})$/.exec(dueTime);
        fd.due_at = fd.due_date ? fd.due_date + 'T' + (tm ? String(tm[1]).padStart(2, '0') + ':' + tm[2] : '10:00') : '';
        S.tk = { title: fd.title, type: fd.type, who: fd.assigned_to, due: fd.due_at, status: fd.status || 'open', desc: fd.description, err: '' };
        if (window.SAP && SAP.date && SAP.date.check && SAP.date.check(form)) return;
        if (dueTime && (!tm || +tm[1] > 23 || +tm[2] > 59)) { S.tk.err = 'Hora no válida: escribe HH:MM en 24 h (p. ej. 16:30).'; renderModal(); return; }
        if (!fd.title.trim()) { S.tk.err = 'Escribe el nombre de la tarea.'; renderModal(); return; }
        if (!fd.assigned_to) { S.tk.err = 'Elige el responsable de la tarea.'; renderModal(); return; }
        var body = { title: fd.title.trim(), assigned_to: fd.assigned_to, description: fd.description || null, due_at: fd.due_at || null };
        if (fd.type) body.type = fd.type;
        if (fd.status && fd.status !== 'open') body.status = fd.status;
        act('task', body, 'Tarea creada: ' + fd.title.trim()).then(function (r) {
            if (r && r.ok) { S.tk = null; closeModal(); }
            else if (r) { S.tk.err = errText(r); renderModal(); }
        });
    }
    function submitCust(form) {
        var L = D.selected;
        var fd = Object.fromEntries(new FormData(form).entries());
        S.cu = fd;
        if (!String(fd.full_name || '').trim()) { S.custErr = 'Escribe el nombre completo.'; renderModal(); return; }
        if (C.embed) fd.embed = '1';
        post(idUrl(U.customer, L.id), fd, { follow: false }).then(function (res) {
            if (!res) return;
            if (!res.ok) { S.custErr = errText(res); renderModal(); return; }
            // «+ Nuevo negocio» se abre solo si el lead aún no tiene negocio (si ya lo tiene, queda cerrado).
            var hasDeal = !!(L.deals && L.deals.length);
            S.cu = null; S.custErr = ''; S.newDealOpen = hasDeal ? null : true;
            closeModal();
            say('ok', L.name + ' ya es cliente' + (hasDeal ? '' : ' · ahora puedes crear su negocio'));
            load({ lead: L.id, keepDrafts: true });
        });
    }

    // Cotización guardada dentro del modal (admin.quotes.create?embed=1).
    window.addEventListener('message', function (e) {
        if (e.origin !== window.location.origin || !e.data || e.data.type !== 'equiterm:quote-saved') return;
        if (S.modal === 'quote') closeModal();
        if (S.sel) load({ lead: S.sel, keepDrafts: true });
    });

    // ── en vivo: la misma huella que la bandeja clásica (admin.leads-inbox.live), cada 5 s ──
    if (U.live) {
        setInterval(function () {
            if (document.visibilityState !== 'visible' || S.busy || S.modal) return;
            SAP.fetchJson(U.live).then(function (res) {
                if (!res.ok || !res.data) return;
                var fp = res.data.fp;
                if (S.fp && fp !== S.fp) load({ lead: S.sel, silent: true, keepDrafts: true });
                S.fp = fp;
            });
        }, 5000);
    }

    // Accesos para complementos (leads-inbox-audience.js). Solo lectura, más say() y reload().
    window.LeadsInbox = {
        root: root,
        box: C.box,
        embed: !!C.embed,
        leavesFrame: leavesFrame,
        selected: function () { return D.selected || null; },
        rows: function () { return (D.rows || []).slice(); },
        say: function (tone, text) { say(tone, text); },
        reload: function () { return load({ lead: S.sel, keepDrafts: true, silent: true }); },
        card: function (key, title, body, open) { return card(key, title, body, open); },
        navigate: function (url) { navigate(url); }
    };

    // ── inicio ──────────────────────────────────────────────────────────
    root.classList.toggle('lw-dark', dark);
    render();
    syncUrl();
    if (SAP.status && D.selected) SAP.status('Conversación con ' + D.selected.name, 'info', { timeout: 4000 });
})();
