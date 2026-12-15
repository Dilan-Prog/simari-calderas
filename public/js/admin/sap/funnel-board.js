/*
 * Embudo de Venta v2 — Vista general (Embudo-vista.dc.html). Pinta KPIs, chips, columnas, tarjetas y lista con los
 * datos de [data-funnel-config] (BoardController + BoardPresenter: los mismos del Embudo clásico) y recalcula todo en
 * vivo con las reglas del diseño (filtros, orden, conteos, pronóstico ponderado).
 *
 * Acciones (endpoints reales):
 *  - arrastrar una tarjeta → admin.whatsapp-funnel.move-stage / move-lead (Deshacer = mover de regreso);
 *  - abrir una tarjeta → «Ficha del lead» en modal: la Bandeja de leads con embed=1 (v2 si está encendida);
 *  - Nuevo chat → admin.whatsapp-funnel.new-chat (o la pantalla admin.funnel-v2.create si ui.sap_funnel_create está encendido);
 *  - Convertir en negocio → admin.funnel-v2.lead.deal (tarjeta con lead) o admin.whatsapp-funnel.create-deal;
 *  - Asignar → admin.funnel-v2.lead.assign o admin.whatsapp-funnel.reassign-agent;
 *  - Crear cotización → Cotizaciones · Crear con el cliente y el negocio del lead;
 *  - Configuración → admin.funnel-v2.settings (cuenta de WhatsApp preferida);
 *  - Actualizar → admin.funnel-v2.data; Exportar → admin.sap.table-export; Imprimir → window.print().
 */
(function () {
    'use strict';
    var root = document.querySelector('[data-funnel-v2]');
    if (!root) return;
    var SAP = window.SAP || {};
    var cfg = {};
    try { cfg = JSON.parse(root.querySelector('[data-funnel-config]').textContent || '{}'); } catch (e) { cfg = {}; }
    var U = cfg.urls || {};

    // ---------- constantes del diseño ----------
    var IC = {
        newChat: 'M7.9 20A9 9 0 1 0 4 16.1L2 22ZM8 12h8M12 8v8',
        inbox: 'M22 12h-6l-2 3h-4l-2-3H2M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z',
        quote: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M9 15h6M12 18v-6',
        deal: 'M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16M4 6h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2Z',
        assign: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM19 8v6M22 11h-6',
        cfg: 'M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4',
        cloud: 'M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z',
        qr: 'M3 3h5v5H3ZM16 3h5v5h-5ZM3 16h5v5H3ZM21 16h-3a2 2 0 0 0-2 2v3M21 21v.01M12 7v3a2 2 0 0 1-2 2H7M3 12h.01M12 3h.01M12 16v.01M16 12h1M21 12v.01M12 21v-1',
        mail: 'M22 6l-10 7L2 6M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
        form: 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 3h6v4H9ZM9 12h6M9 16h4',
        phone: 'M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z',
        clock: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
        user: 'M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
        flag: 'M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1zM4 22v-7'
    };
    var CH = {
        api: { t: 'API', bg: '#e8effd', fg: '#1d4ed8', ic: IC.cloud, full: 'WhatsApp API' },
        qr: { t: 'QR', bg: '#f1ebfd', fg: '#6d28d9', ic: IC.qr, full: 'WhatsApp QR' },
        correo: { t: 'Correo', bg: '#f0f1f3', fg: '#4b5563', ic: IC.mail, full: 'Correo' },
        formulario: { t: 'Formulario', bg: '#fff4ec', fg: '#c2410c', ic: IC.form, full: 'Formulario web' },
        llamada: { t: 'Llamada', bg: '#fef3c7', fg: '#a16207', ic: IC.phone, full: 'Llamada' },
        manual: { t: 'Manual', bg: '#f0f1f3', fg: '#4b5563', ic: IC.user, full: 'Captura manual' },
        cotizacion: { t: 'Cotización', bg: '#f0f1f3', fg: '#4b5563', ic: IC.quote, full: 'Cotización' },
        whatsapp: { t: 'WhatsApp', bg: '#e6f4ea', fg: '#15803d', ic: IC.cloud, full: 'WhatsApp' }
    };
    var DUE = { vencida: ['#fde8e8', '#b91c1c'], hoy: ['#fef3c7', '#a16207'], manana: ['#e8effd', '#1d4ed8'], semana: ['#f0f1f3', '#4b5563'], despues: ['#f0f1f3', '#4b5563'], sin_fecha: ['#f0f1f3', '#4b5563'] };
    var AV = [['#E9F6EE', '#0F7B3F'], ['#EBF1FD', '#1D5FD0'], ['#FEF6E7', '#B45309'], ['#F1EBFD', '#6d28d9'], ['#FDECEC', '#C81E1E']];

    // ---------- estado ----------
    var S = {
        items: cfg.items || [], stages: cfg.stages || [], agents: cfg.agents || [],
        q: '', agentF: '', sort: 'reciente', view: 'board', chips: {}, chans: [],
        sel: null, dragKey: null, hotCol: null
    };
    var loadedAt = Date.now();

    // ---------- utilidades ----------
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function svg(d, size, sw) { return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>'; }
    function strip(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function money(n) { return '$' + Math.round(n).toLocaleString('es-MX'); }
    function moneyK(n) { return n >= 1000000 ? '$' + (Math.round(n / 10000) / 100) + 'M' : (n >= 1000 ? '$' + Math.round(n / 1000).toLocaleString('es-MX') + 'k' : '$' + Math.round(n)); }
    function ago(m) { return m < 1 ? 'ahora' : (m < 60 ? m + ' min' : (m < 1440 ? Math.floor(m / 60) + ' h' : Math.floor(m / 1440) + ' d')); }
    function minsSince(iso) { if (!iso) return null; var t = Date.parse(iso); return isNaN(t) ? null : Math.max(0, Math.floor((Date.now() - t) / 60000)); }
    function pad2(n) { return (n < 10 ? '0' : '') + n; }
    function cardDate(iso) {
        if (!iso) return '';
        var d = new Date(iso); if (isNaN(d.getTime())) return '';
        var today = new Date(); today.setHours(0, 0, 0, 0);
        var day = new Date(d.getTime()); day.setHours(0, 0, 0, 0);
        var diff = Math.round((today - day) / 86400000);
        if (diff === 0) return pad2(d.getHours()) + ':' + pad2(d.getMinutes());
        if (diff === 1) return 'Ayer';
        // DD/MM/AAAA con el formateador SAP compartido (sap-datepicker.js); respaldo local si no cargó.
        var iso = d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
        return window.SAP && SAP.date && SAP.date.format ? SAP.date.format(iso) : pad2(d.getDate()) + '/' + pad2(d.getMonth() + 1) + '/' + d.getFullYear();
    }
    function initials(s) {
        var w = String(s || '').replace(/^(Ing\.|Lic\.|Dr\.|Arq\.)\s+/, '').replace(/[^A-Za-zÁÉÍÓÚÑáéíóúñ\s]/g, '').trim().split(/\s+/).filter(Boolean);
        if (!w.length) return '#';
        return (w[0][0] + (w[1] ? w[1][0] : '')).toUpperCase();
    }
    function hasLetters(s) { return /[A-Za-zÁÉÍÓÚÑáéíóúñ]/.test(String(s || '')); }
    function stageOf(id) { for (var i = 0; i < S.stages.length; i++) if (S.stages[i].id === id) return S.stages[i]; return S.stages[0] || { id: null, name: '—', prob: 0, accent: '#8b93a1' }; }
    function isOpenStage(st) { return st && !st.won && !st.lost; }
    function agentOf(id) { for (var i = 0; i < S.agents.length; i++) if (S.agents[i].id === id) return S.agents[i]; return null; }
    function itemOf(key) { for (var i = 0; i < S.items.length; i++) if (S.items[i].key === key) return S.items[i]; return null; }
    function numId(key) { return parseInt(String(key).slice(1), 10) || 0; }
    function ch(it) { return CH[it.ch] || CH.manual; }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone, opts); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

    // Tiempos de Configuración del embudo (funnel.sla.*): «Sin responder» cuenta pasadas slaH horas sin contestar,
    // el chip se pone rojo pasadas redH horas, y «Requieren atención» suma las reglas encendidas.
    var SLA = cfg.sla || {};
    var slaMins = (Number(SLA.unansweredHours) || 48) * 60;
    var redMins = (Number(SLA.redHours) || 48) * 60;
    var slaRules = SLA.rules || { sinresp: true, vencidas: true };

    // Derivados del diseño (derive): minutos sin responder, ventana de 24 h, última actividad.
    function D(it) {
        var elapsed = Math.floor((Date.now() - loadedAt) / 60000);
        var unans = it.unansAt ? minsSince(it.unansAt) : null;
        return {
            unans: unans,
            late: unans != null && unans >= slaMins,
            win: it.winMin == null ? null : Math.max(0, it.winMin - elapsed),
            lastAct: minsSince(it.lastAt),
            disp: it.name || it.phone || it.email || 'Contacto'
        };
    }

    // ---------- filtros ----------
    function pass(it, skip) {
        var d = D(it); var c = S.chips;
        var qn = strip(S.q).trim();
        if (qn && strip([it.name, it.phone, it.company, it.product, it.email].join(' ')).indexOf(qn) < 0) return false;
        if (S.agentF === 'none' && it.agentId) return false;
        if (S.agentF && S.agentF !== 'none' && String(it.agentId) !== S.agentF) return false;
        if (skip !== 'sinresp' && c.sinresp && !d.late) return false;
        if (skip !== 'sinleer' && c.sinleer && !(it.unread > 0)) return false;
        if (skip !== 'ventana' && c.ventana && !(d.win > 0)) return false;
        if (skip !== 'mios' && c.mios && it.agentId !== cfg.meId) return false;
        if (skip !== 'vencidas' && c.vencidas && !it.overdue) return false;
        if (skip !== 'prio' && c.prio && !it.prio) return false;
        if (skip !== 'chan' && S.chans.length && S.chans.indexOf(it.ch) < 0) return false;
        return true;
    }
    function anyFilter() { return !!(strip(S.q).trim() || S.agentF || S.chans.length || Object.keys(S.chips).some(function (k) { return S.chips[k]; })); }
    function sorter(a, b) {
        var da = D(a), db = D(b);
        if (S.sort === 'valor') return (b.value || 0) - (a.value || 0);
        if (S.sort === 'espera') return (db.unans == null ? -1 : db.unans) - (da.unans == null ? -1 : da.unans);
        return (da.lastAct == null ? 1e9 : da.lastAct) - (db.lastAct == null ? 1e9 : db.lastAct);
    }
    function shown() { return S.items.filter(function (it) { return pass(it); }); }

    // ---------- KPIs ----------
    var kpiBox = root.querySelector('[data-kpis]');
    function renderKpis() {
        if (!kpiBox) return;
        var all = S.items;
        var open = all.filter(function (it) { return isOpenStage(stageOf(it.stageId)); });
        var won = all.filter(function (it) { return stageOf(it.stageId).won; });
        var lostN = all.filter(function (it) { return stageOf(it.stageId).lost; }).length;
        var sumV = function (arr) { return arr.reduce(function (a, it) { return a + (it.value || 0); }, 0); };
        var weighted = open.reduce(function (a, it) { return a + (it.value || 0) * (stageOf(it.stageId).prob || 0) / 100; }, 0);
        var unansN = open.filter(function (it) { return D(it).late; }).length;
        var overN = all.filter(function (it) { return it.overdue; }).length;
        var winN2 = open.filter(function (it) { var w = D(it).win; return w != null && w > 0 && w < 120; }).length;
        var noAgN = open.filter(function (it) { return !it.agentId; }).length;
        var attParts = [], attN = 0;
        if (slaRules.sinresp) { attN += unansN; attParts.push(unansN + ' sin responder'); }
        if (slaRules.vencidas) { attN += overN; attParts.push(overN + ' tareas vencidas'); }
        if (slaRules.ventana) { attN += winN2; attParts.push(winN2 + ' ventana por cerrar'); }
        if (slaRules.sin_responsable) { attN += noAgN; attParts.push(noAgN + ' sin responsable'); }
        var winN = all.filter(function (it) { return D(it).win > 0; }).length;
        var rate = (won.length + lostN) ? Math.round(won.length / (won.length + lostN) * 100) : 0;
        var empty = !S.stages.length;
        var k = [
            ['VALOR EN EMBUDO', moneyK(sumV(open)), open.filter(function (i) { return i.value; }).length + ' con valor de ' + open.length + ' abiertos', '#17191c'],
            ['PRONÓSTICO PONDERADO', moneyK(weighted), 'según la probabilidad de cada etapa', '#17191c'],
            ['VENTAS CERRADAS', moneyK(sumV(won)), won.length + ' ganadas · ' + rate + '% tasa de cierre', '#15803d'],
            ['REQUIEREN ATENCIÓN', String(attN), attParts.join(' · ') || '—', attN ? '#b91c1c' : '#15803d'],
            ['VENTANAS 24 H ABIERTAS', String(winN), 'API oficial: escribir sin plantilla', '#17191c']
        ];
        kpiBox.innerHTML = k.map(function (x) {
            return '<div class="fv2-kpi"><span class="fv2-kpi__l">' + esc(x[0]) + '</span>'
                + '<span class="fv2-kpi__v" style="color: ' + (empty ? '#17191c' : x[3]) + ';">' + esc(empty ? '—' : x[1]) + '</span>'
                + '<span class="fv2-kpi__s">' + esc(empty ? '—' : x[2]) + '</span></div>';
        }).join('');
    }

    // ---------- chips ----------
    var chipBox = root.querySelector('[data-chips]');
    var CHIPS = [
        { k: 'sinresp', n: 'Sin responder', ic: IC.clock, tip: 'El cliente escribió y nadie ha contestado', test: function (it) { return D(it).late; } },
        { k: 'sinleer', n: 'Sin leer', test: function (it) { return it.unread > 0; } },
        { k: 'ventana', n: 'Ventana abierta', tip: 'API oficial: puedes escribir sin plantilla', test: function (it) { return D(it).win > 0; } },
        { k: 'mios', n: 'Míos', ic: IC.user, tip: (agentOf(cfg.meId) ? 'Asignados a ' + agentOf(cfg.meId).name : 'Asignados a mí'), test: function (it) { return it.agentId === cfg.meId; } },
        { k: 'vencidas', n: 'Tareas vencidas', test: function (it) { return it.overdue; } },
        { k: 'prio', n: 'Prioridad alta', ic: IC.flag, test: function (it) { return it.prio; } }
    ];
    var CHANS = [['api', 'WhatsApp API'], ['qr', 'WhatsApp QR'], ['correo', 'Correo'], ['formulario', 'Formulario'], ['llamada', 'Llamada']];
    function renderChips() {
        if (!chipBox) return;
        var html = CHIPS.map(function (c) {
            var on = !!S.chips[c.k];
            var count = S.items.filter(function (it) { return pass(it, c.k) && c.test(it); }).length;
            return '<button type="button" class="fv2-chip" data-chip="' + c.k + '" aria-pressed="' + on + '" title="' + esc(c.tip || c.n) + '">'
                + (c.ic ? svg(c.ic, 13) : '') + esc(c.n) + '<span class="fv2-chip__n">' + count + '</span></button>';
        }).join('');
        html += CHANS.map(function (c, i) {
            var on = S.chans.indexOf(c[0]) >= 0;
            var count = S.items.filter(function (it) { return pass(it, 'chan') && it.ch === c[0]; }).length;
            return (i === 0 ? '<span class="fv2-chips__lbl">CANAL</span>' : '')
                + '<button type="button" class="fv2-chip" data-chan="' + c[0] + '" aria-pressed="' + on + '" title="' + esc(CH[c[0]].full) + '">'
                + svg(CH[c[0]].ic, 13) + esc(c[1]) + '<span class="fv2-chip__n">' + count + '</span></button>';
        }).join('');
        if (anyFilter()) html += '<button type="button" class="fv2-lnk fv2-chips__clear" data-clear>Limpiar filtros (' + shown().length + ' de ' + S.items.length + ')</button>';
        chipBox.innerHTML = html;
    }
    if (chipBox) chipBox.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) return;
        if (b.hasAttribute('data-clear')) {
            S.chips = {}; S.chans = []; S.q = ''; S.agentF = '';
            var qi = root.querySelector('[data-q]'); if (qi) qi.value = '';
            var ai = root.querySelector('[data-agent]'); if (ai) ai.value = '';
            status('Filtros quitados', 'info');
        } else if (b.hasAttribute('data-chip')) {
            var k = b.getAttribute('data-chip'); S.chips[k] = !S.chips[k];
            var def = CHIPS.filter(function (c) { return c.k === k; })[0];
            status('Filtro «' + def.n + '» ' + (S.chips[k] ? 'activado' : 'quitado'), 'info');
        } else if (b.hasAttribute('data-chan')) {
            var c = b.getAttribute('data-chan'); var ix = S.chans.indexOf(c);
            if (ix >= 0) S.chans.splice(ix, 1); else S.chans.push(c);
        }
        render();
    });

    // ---------- tarjetas ----------
    function cardHtml(it) {
        var d = D(it), c = ch(it), sel = S.sel === it.key;
        var av = AV[numId(it.key) % 5];
        var ag = it.agentId ? (agentOf(it.agentId) || { name: it.agentName || '', bg: '#f0f1f3', fg: '#4b5563' }) : null;
        var tags = '<span class="fv2-tag" title="' + esc(c.full) + '" style="color: ' + c.fg + '; background: ' + c.bg + ';">' + svg(c.ic, 10, 2.4) + esc(c.t) + '</span>';
        if (it.ch === 'api') {
            var wt, wbg, wfg, wtip;
            if (d.win > 0) { var h = Math.floor(d.win / 60); wt = '24 h · quedan ' + (h >= 1 ? h + ' h' : d.win + ' min'); wbg = d.win <= 240 ? '#fef3c7' : '#e6f4ea'; wfg = d.win <= 240 ? '#a16207' : '#15803d'; wtip = 'Ventana de 24 h abierta: puedes escribir texto libre'; }
            else { wt = 'Ventana cerrada'; wbg = '#f0f1f3'; wfg = '#4b5563'; wtip = 'Solo plantillas aprobadas hasta que el cliente responda'; }
            tags += '<span class="fv2-tag" title="' + esc(wtip) + '" style="color: ' + wfg + '; background: ' + wbg + ';">' + esc(wt) + '</span>';
        }
        if (d.unans != null) {
            var red = d.unans >= redMins;
            tags += '<span class="fv2-tag" title="El cliente escribió y nadie ha contestado" style="color: ' + (red ? '#b91c1c' : '#a16207') + '; background: ' + (red ? '#fde8e8' : '#fef3c7') + ';">' + svg(IC.clock, 10, 2.4) + 'Sin responder · ' + esc(ago(d.unans)) + '</span>';
        }
        if (it.task) {
            var tk = DUE[it.task.due] || DUE.sin_fecha; var tt = it.task.label + ' · ' + it.task.t;
            tags += '<span class="fv2-tag fv2-tag--task" title="' + esc(tt) + '" style="color: ' + tk[1] + '; background: ' + tk[0] + ';">' + esc(tt) + '</span>';
        }
        var end = (it.unread > 0 ? '<span class="fv2-unread" title="Mensajes sin leer">' + it.unread + '</span>' : '')
            + (ag
                ? '<span class="fv2-ag" title="Responsable: ' + esc(ag.name) + '" style="background: ' + ag.bg + '; color: ' + ag.fg + '; border: 1px solid ' + ag.bg + ';">' + esc(initials(ag.name)) + '</span>'
                : '<span class="fv2-ag" title="Sin asignar" style="background: #ffffff; color: #6b7280; border: 1px dashed #9ca3af;">+</span>');
        var aria = d.disp + ', ' + (it.product || '') + (it.value != null ? ', ' + money(it.value) : '') + ', canal ' + c.full + (d.unans != null ? ', sin responder ' + ago(d.unans) : '') + (it.unread ? ', ' + it.unread + ' sin leer' : '');
        var sub = it.product || it.company || '—';
        var prev = it.preview ? (it.prevOut ? '<b>Tú: </b>' : '') + esc(it.preview) : '—';
        return '<button type="button" class="fv2-card' + (sel ? ' is-sel' : '') + (it.unread > 0 ? ' is-unread' : '') + (S.dragKey === it.key ? ' is-drag' : '') + '" draggable="true"'
            + ' data-key="' + esc(it.key) + '"' + (it.convId ? ' data-conv-id="' + it.convId + '"' : '') + (it.leadId ? ' data-lead-id="' + it.leadId + '"' : '')
            + ' aria-label="' + esc(aria) + '" aria-pressed="' + sel + '">'
            + '<span class="fv2-card__top"><span class="fv2-av-w"><span class="fv2-av" style="background: ' + av[0] + '; color: ' + av[1] + ';">' + esc(hasLetters(it.name) ? initials(it.name) : '#') + '</span>'
            + (it.isConv ? '<span class="fv2-av__wa" title="WhatsApp"></span>' : '') + '</span>'
            + '<span class="fv2-card__id"><span class="fv2-card__l1">' + (it.prio ? '<span class="fv2-card__prio" title="Prioridad alta"></span>' : '')
            + '<b class="fv2-card__name">' + esc(d.disp) + '</b><small class="fv2-card__date">' + esc(cardDate(it.lastAt)) + '</small></span>'
            + '<span class="fv2-card__l2"><span class="fv2-card__sub">' + esc(sub) + '</span>' + (it.value != null ? '<strong class="fv2-card__val">' + esc(money(it.value)) + '</strong>' : '') + '</span></span></span>'
            + '<span class="fv2-card__prev fv2-clamp2">' + prev + '</span>'
            + '<span class="fv2-card__tags">' + tags + '<span class="fv2-card__end">' + end + '</span></span>'
            + '</button>';
    }

    // ---------- columnas ----------
    var colsBox = root.querySelector('[data-cols]');
    function renderBoard(list) {
        if (!colsBox) return;
        var sumV = function (arr) { return arr.reduce(function (a, it) { return a + (it.value || 0); }, 0); };
        var maxVal = Math.max.apply(null, [1].concat(S.stages.map(function (s) { return sumV(list.filter(function (it) { return it.stageId === s.id; })); })));
        colsBox.innerHTML = S.stages.map(function (s) {
            var mine = list.filter(function (it) { return it.stageId === s.id; }).sort(sorter);
            var all = S.items.filter(function (it) { return it.stageId === s.id; });
            var v = sumV(mine), open = isOpenStage(s), hot = S.hotCol === s.id && S.dragKey != null;
            var unread = mine.filter(function (it) { return it.unread > 0; }).length;
            var na = mine.filter(function (it) { return D(it).late; }).length;
            var count = mine.length === all.length ? String(mine.length) : mine.length + ' de ' + all.length;
            var empty = '';
            if (!mine.length) {
                empty = '<div class="fv2-col__empty"><b>' + (hot ? 'Suelta aquí' : (all.length ? 'Nada con estos filtros' : 'Sin contactos aquí')) + '</b><span>'
                    + (all.length ? 'Quita filtros para ver los ' + all.length : 'Arrastra una tarjeta a esta etapa.') + '</span></div>';
            }
            return '<section class="fv2-col" data-stage-id="' + s.id + '" aria-label="' + esc('Etapa ' + s.name + ', ' + plural(mine.length, 'contacto', 'contactos')) + '" style="--ac: ' + esc(s.accent) + ';">'
                + '<div class="fv2-col__h"><div class="fv2-col__t"><b>' + esc(s.name) + '</b><span class="fv2-col__n">' + esc(count) + '</span>'
                + '<span class="fv2-col__p" title="Probabilidad de cierre de la etapa">' + (open ? s.prob + '%' : '') + '</span></div>'
                + '<div class="fv2-col__v"><strong>' + esc(moneyK(v)) + '</strong><small>' + esc(open ? 'pond. ' + moneyK(v * s.prob / 100) : (s.won ? 'ganado' : 'perdido')) + '</small></div>'
                + '<span class="fv2-col__bar" aria-hidden="true"><span style="width: ' + Math.round(v / maxVal * 100) + '%;"></span></span></div>'
                + '<div class="fv2-col__list fv2-scr' + (hot ? ' is-hot' : '') + '" data-drop="' + s.id + '">' + mine.map(cardHtml).join('') + empty + '</div>'
                + '<div class="fv2-col__f"><span>' + (unread ? unread + ' sin leer' : 'Todo leído') + '</span>'
                + '<b class="' + (na ? 'is-bad' : '') + '">' + (open ? (na ? na + ' sin responder' : 'Al día') : '') + '</b></div>'
                + '</section>';
        }).join('');
    }

    // ---------- lista ----------
    var rowsBox = root.querySelector('[data-rows]');
    var noRows = root.querySelector('[data-no-rows]');
    function rowsOf(list) {
        return S.stages.reduce(function (acc, s) { return acc.concat(list.filter(function (it) { return it.stageId === s.id; }).sort(sorter)); }, []);
    }
    function renderList(list) {
        if (!rowsBox) return;
        var rows = rowsOf(list);
        rowsBox.innerHTML = rows.map(function (it) {
            var d = D(it), c = ch(it), s = stageOf(it.stageId), ag = it.agentId ? agentOf(it.agentId) : null;
            var wt = '—', wbg = '#f0f1f3', wfg = '#4b5563';
            if (it.ch === 'api') {
                if (d.win > 0) { var h = Math.floor(d.win / 60); wt = '24 h · quedan ' + (h >= 1 ? h + ' h' : d.win + ' min'); wbg = d.win <= 240 ? '#fef3c7' : '#e6f4ea'; wfg = d.win <= 240 ? '#a16207' : '#15803d'; }
                else wt = 'Ventana cerrada';
            } else if (it.ch === 'qr') wt = 'QR · sin ventana';
            var naRed = d.unans != null && d.unans >= redMins;
            return '<tr class="' + (S.sel === it.key ? 'is-sel' : '') + '">'
                + '<td><button type="button" class="fv2-lnk fv2-tbl__name" data-open="' + esc(it.key) + '">' + esc(d.disp) + '</button><div class="fv2-tbl__sub">' + esc(it.product || it.company || '—') + '</div></td>'
                + '<td><span class="fv2-tbl__st"><i style="background: ' + esc(s.accent) + ';"></i>' + esc(s.name) + '</span></td>'
                + '<td><span class="fv2-tbl__tag" style="color: ' + c.fg + '; background: ' + c.bg + ';">' + esc(c.t) + '</span></td>'
                + '<td class="r fv2-tbl__val">' + (it.value != null ? esc(money(it.value)) : '—') + '</td>'
                + '<td class="fv2-tbl__ag">' + esc(ag ? ag.name : (it.agentName || 'Sin asignar')) + '</td>'
                + '<td>' + (wt === '—' ? '—' : '<span class="fv2-tbl__tag" style="color: ' + wfg + '; background: ' + wbg + ';">' + esc(wt) + '</span>') + '</td>'
                + '<td class="fv2-tbl__na" style="color: ' + (d.unans != null ? (naRed ? '#b91c1c' : '#a16207') : '#6b7280') + ';">' + (d.unans != null ? esc(ago(d.unans)) : '—') + '</td>'
                + '<td>' + (it.task ? esc(it.task.label + ' · ' + it.task.t) : 'Sin actividad') + '</td>'
                + '</tr>';
        }).join('');
        if (noRows) noRows.hidden = rows.length > 0;
    }

    // ---------- render general ----------
    var boardBox = root.querySelector('[data-board]');
    var listBox = root.querySelector('[data-list]');
    function render() {
        var list = shown();
        renderKpis();
        renderChips();
        if (S.view === 'list') renderList(list); else renderBoard(list);
        if (boardBox) boardBox.hidden = S.view === 'list';
        if (listBox) listBox.hidden = S.view !== 'list';
        root.querySelectorAll('[data-view]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-view') === S.view ? 'true' : 'false'); });
        var tot = root.querySelector('[data-total]'); if (tot) tot.textContent = plural(S.items.length, 'contacto', 'contactos');
        if (SAP.statusMeta) SAP.statusMeta(plural(S.items.length, 'contacto', 'contactos'));
        syncActions();
        syncPositions(list);
    }

    // ---------- barra de acciones: íconos del diseño y habilitación ----------
    var ACT_ICONS = { 'new-chat': IC.newChat, inbox: IC.inbox, quote: IC.quote, deal: IC.deal, assign: IC.assign, settings: IC.cfg };
    Object.keys(ACT_ICONS).forEach(function (id) {
        document.querySelectorAll('[data-sap-action="' + id + '"] svg.sap-btn__icon:not(.sap-btn__caret) path').forEach(function (p) { p.setAttribute('d', ACT_ICONS[id]); });
    });
    function setAct(id, on, tip) {
        if (SAP.actions) SAP.actions.setEnabled(id, on);
        document.querySelectorAll('[data-sap-action="' + id + '"]').forEach(function (b) { if (tip) b.setAttribute('data-sap-tip', tip); });
    }
    function syncActions() {
        var it = S.sel ? itemOf(S.sel) : null;
        var need = 'Abre una tarjeta primero';
        var name = it ? D(it).disp : '';
        setAct('quote', !!it && !!cfg.canQuote, !it ? need : (cfg.canQuote ? 'Crear cotización para ' + name : 'Sin permiso para crear cotizaciones'));
        setAct('deal', !!it && !it.hasDeal && !!cfg.canEdit, !it ? need : (it.hasDeal ? 'Ya tiene el negocio ' + (it.dealFolio || '') : (cfg.canEdit ? 'Crear negocio ligado al lead' : 'Sin permiso para editar el embudo')));
        setAct('assign', !!it && !!cfg.canEdit, !it ? need : (cfg.canEdit ? 'Cambiar responsable' : 'Sin permiso para editar el embudo'));
    }

    // ---------- posiciones de la barra estándar ----------
    function syncPositions(list) {
        if (!SAP.stb || !SAP.stb.setPositions) return;
        var rows = rowsOf(list);
        if (!rows.length) { SAP.stb.setPositions(null); return; }
        var cur = S.sel ? rows.findIndex(function (x) { return x.key === S.sel; }) + 1 : 0;
        SAP.stb.setPositions({
            unit: 'contacto', cur: cur || 1, total: rows.length,
            head: rows.length + ' visibles',
            title: cur ? 'Contacto ' + cur + ' de ' + rows.length : 'Contactos visibles: ' + rows.length,
            prevTip: 'Contacto anterior', nextTip: 'Contacto siguiente',
            items: rows.map(function (x, i) { return { n: i + 1, t: D(x).disp + ' · ' + stageOf(x.stageId).name }; }),
            go: function (n) { var x = rows[n - 1]; if (x) openCard(x.key); }
        });
    }

    // ---------- arrastrar y soltar ----------
    if (colsBox) {
        colsBox.addEventListener('dragstart', function (e) {
            var c = e.target.closest && e.target.closest('.fv2-card'); if (!c) return;
            S.dragKey = c.getAttribute('data-key');
            try { e.dataTransfer.setData('text/plain', S.dragKey); e.dataTransfer.effectAllowed = 'move'; } catch (err) { /* sin dataTransfer */ }
            c.classList.add('is-drag');
        });
        colsBox.addEventListener('dragend', function () {
            if (S.dragKey != null || S.hotCol != null) { S.dragKey = null; S.hotCol = null; render(); }
        });
        colsBox.addEventListener('dragover', function (e) {
            var z = e.target.closest && e.target.closest('[data-drop]'); if (!z || S.dragKey == null) return;
            e.preventDefault();
            var id = parseInt(z.getAttribute('data-drop'), 10);
            if (S.hotCol !== id) {
                S.hotCol = id;
                colsBox.querySelectorAll('[data-drop]').forEach(function (x) { x.classList.toggle('is-hot', x === z); });
            }
        });
        colsBox.addEventListener('dragleave', function (e) {
            var z = e.target.closest && e.target.closest('[data-drop]');
            if (z && !z.contains(e.relatedTarget)) { z.classList.remove('is-hot'); if (S.hotCol === parseInt(z.getAttribute('data-drop'), 10)) S.hotCol = null; }
        });
        colsBox.addEventListener('drop', function (e) {
            var z = e.target.closest && e.target.closest('[data-drop]'); if (!z) return;
            e.preventDefault();
            var key = S.dragKey;
            try { var raw = e.dataTransfer.getData('text/plain'); if (raw) key = raw; } catch (err) { /* nada */ }
            S.dragKey = null; S.hotCol = null;
            if (key) move(key, parseInt(z.getAttribute('data-drop'), 10), 'arrastre');
            else render();
        });
        colsBox.addEventListener('click', function (e) {
            var c = e.target.closest && e.target.closest('.fv2-card'); if (!c) return;
            openCard(c.getAttribute('data-key'));
        });
    }
    if (rowsBox) rowsBox.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-open]'); if (b) openCard(b.getAttribute('data-open'));
    });

    function move(key, toStage, via, isUndo) {
        var it = itemOf(key);
        if (!it || it.stageId === toStage) { render(); return; }
        var from = it.stageId, st = stageOf(toStage);
        it.stageId = toStage;
        render();
        SAP.fetchJson(it.moveUrl, { method: 'POST', body: { to_stage_id: toStage } }).then(function (r) {
            if (!r.ok) {
                it.stageId = from; render();
                var m = (r.data && (r.data.message || (r.data.errors && Object.values(r.data.errors)[0]))) || 'No se pudo mover el contacto.';
                status(Array.isArray(m) ? m[0] : m, 'bad');
                return;
            }
            if (isUndo) { status('Movimiento deshecho · regresó a ' + st.name, 'warn'); return; }
            var extra = st.won && !it.hasDeal ? ' · sin negocio ligado: conviene «Convertir en negocio»' : '';
            status(D(it).disp + ' → ' + st.name + (via ? ' (' + via + ')' : '') + ' · la etapa del lead se sincroniza con la Bandeja; el negocio no se mueve' + extra, 'ok', {
                actions: [{ label: 'Deshacer', onClick: function () { move(key, from, null, true); } }]
            });
        }).catch(function () { it.stageId = from; render(); status('Error de red al mover el contacto.', 'bad'); });
    }

    // ---------- Ficha del lead (modal con la bandeja incrustada) ----------
    var leadModal = document.querySelector('[data-lead-modal]');
    var leadFrame = document.querySelector('[data-lead-frame]');
    var leadFull = document.querySelector('[data-lead-full]');
    var leadWho = document.querySelector('[data-lead-who]');
    var leadLoads = 0;
    var crumbs = document.querySelector('.sap-crumbs');
    var crumbsHtml = crumbs ? crumbs.innerHTML : '';
    function withEmbed(url) { return url + (url.indexOf('?') === -1 ? '?' : '&') + 'embed=1'; }
    function openCard(key) {
        var it = itemOf(key); if (!it) return;
        S.sel = key;
        render();
        if (!leadModal || !leadFrame || !it.openUrl) { if (it.openUrl) window.location.href = it.openUrl; return; }
        leadLoads = 0;
        leadFrame.src = withEmbed(it.openUrl);
        if (leadFull) leadFull.href = it.openUrl;
        if (leadWho) leadWho.textContent = D(it).disp + ' · ' + (it.company || 'Sin empresa');
        leadModal.hidden = false;
        document.body.style.overflow = 'hidden';
        if (crumbs) {
            crumbs.innerHTML = '<li>Ventas</li><li class="sap-crumbs__sep" aria-hidden="true">›</li>'
                + '<li><button type="button" class="sap-crumbs__link fv2-lnk" data-crumb-close title="Cerrar la conversación y volver al tablero" style="font: 400 12.5px Inter, sans-serif; color: #4b5563;">Embudo de Venta</button></li>'
                + '<li class="sap-crumbs__sep" aria-hidden="true">›</li><li class="sap-crumbs__current" aria-current="page">' + esc(D(it).disp) + '</li>';
        }
        var unread = it.unread;
        status('Abierta: ' + D(it).disp + (unread ? ' · ' + plural(unread, 'mensaje sin leer', 'mensajes sin leer') : ''), 'info');
        var x = leadModal.querySelector('[data-lead-close]'); if (x) x.focus();
    }
    function closeLead() {
        if (!leadModal || leadModal.hidden) return false;
        leadModal.hidden = true;
        document.body.style.overflow = '';
        var changed = leadLoads > 1; // dentro se guardó algo (la página del iframe recargó): el tablero se actualiza
        leadFrame.src = 'about:blank';
        if (crumbs) crumbs.innerHTML = crumbsHtml;
        status('Conversación cerrada', 'info');
        if (changed) refresh(true);
        return true;
    }
    if (leadFrame) leadFrame.addEventListener('load', function () { if (leadFrame.getAttribute('src') !== 'about:blank') leadLoads++; });
    if (leadModal) {
        leadModal.addEventListener('mousedown', function (e) { if (e.target === leadModal) closeLead(); });
        var lc = leadModal.querySelector('[data-lead-close]'); if (lc) lc.addEventListener('click', closeLead);
    }
    document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-crumb-close]')) { e.preventDefault(); closeLead(); } });

    // ---------- modales ----------
    function mdl(name) { return document.querySelector('[data-mdl="' + name + '"]'); }
    function f(box, k) { return box.querySelector('[data-f="' + k + '"]'); }
    function showErr(box, msg) { var e = box.querySelector('[data-err]'); if (!e) return; e.textContent = msg || ''; e.hidden = !msg; }
    function errText(r, fallback) {
        var d = r && r.data; if (!d) return fallback;
        if (d.errors) { var k = Object.keys(d.errors)[0]; if (k) { var v = d.errors[k]; return Array.isArray(v) ? v[0] : v; } }
        return d.message || fallback;
    }
    var openMdl = null;
    function openModal(name) {
        var box = mdl(name); if (!box) return null;
        closeModal();
        showErr(box, '');
        box.hidden = false; openMdl = box;
        var first = box.querySelector('input:not([disabled]), select:not([disabled]), textarea'); if (first) setTimeout(function () { first.focus(); }, 30);
        return box;
    }
    function closeModal() { if (!openMdl) return false; openMdl.hidden = true; openMdl = null; return true; }
    document.querySelectorAll('[data-mdl]').forEach(function (box) {
        box.addEventListener('click', function (e) {
            if (e.target === box || (e.target.closest && e.target.closest('[data-close]'))) closeModal();
        });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (closeModal() || closeLead()) e.preventDefault();
    });
    function opt(v, t, sel) { return '<option value="' + esc(v) + '"' + (sel ? ' selected' : '') + '>' + esc(t) + '</option>'; }

    // Nuevo chat
    function accountOf(id) { return (cfg.accounts || []).filter(function (a) { return String(a.id) === String(id); })[0] || null; }
    function tplOf(name) { return (cfg.templates || []).filter(function (t) { return t.name === name; })[0] || null; }
    function ncSync(box) {
        var acc = accountOf(f(box, 'account').value);
        var qr = !!(acc && acc.isQr);
        box.querySelectorAll('[data-qr-only]').forEach(function (x) { x.hidden = !qr; });
        box.querySelectorAll('[data-api-only]').forEach(function (x) { x.hidden = qr; });
        var tpl = tplOf(f(box, 'template').value);
        var pb = box.querySelector('[data-params]');
        var prev = (pb.__vals || {});
        pb.innerHTML = (tpl ? tpl.params : []).map(function (p, i) {
            var v = prev[tpl.name + ':' + i] != null ? prev[tpl.name + ':' + i] : (i === 0 ? String(f(box, 'name').value || '').replace(/^(Ing\.|Lic\.|Dr\.|Arq\.)\s+/, '').split(' ')[0] : '');
            return '<input class="fv2-fld fv2-in" data-param="' + i + '" aria-label="Parámetro ' + esc(p) + '" placeholder="' + esc(p) + '" value="' + esc(v) + '">';
        }).join('');
        ncPreview(box);
    }
    function ncParams(box) { return Array.prototype.map.call(box.querySelectorAll('[data-param]'), function (i) { return i.value; }); }
    function ncPreview(box) {
        var tpl = tplOf(f(box, 'template').value), out = box.querySelector('[data-tpl-preview]');
        if (!tpl) { out.textContent = '—'; return; }
        var vals = ncParams(box);
        if (tpl.body) {
            var txt = tpl.body;
            tpl.params.forEach(function (p, i) { var v = vals[i] || '[' + p + ']'; txt = txt.split('{{' + (i + 1) + '}}').join(v).split('%' + (i + 1)).join(v); });
            out.textContent = txt;
        } else {
            out.textContent = 'Plantilla «' + tpl.label + '»' + (tpl.params.length ? ' · ' + tpl.params.map(function (p, i) { return p + ': ' + (vals[i] || '[' + p + ']'); }).join(' · ') : '');
        }
    }
    function openNewChat() {
        if (!S.stages.length) { status('Primero configura un embudo con etapas', 'warn'); return; }
        // Con Embudo · Crear v2 encendido, «Nuevo chat» abre esa pantalla (con el pipeline del tablero).
        if (U.create) { window.location.href = U.create; return; }
        var box = openModal('nc'); if (!box) return;
        ['name', 'company', 'phone', 'text'].forEach(function (k) { f(box, k).value = ''; f(box, k).classList.remove('is-bad'); });
        var accs = cfg.accounts || [];
        f(box, 'account').innerHTML = accs.length
            ? accs.map(function (a) { return opt(a.id, a.name + ' · ' + a.label + (a.isQr ? (a.canSend ? ' (conectado)' : ' (desconectado)') : ''), a.preferred); }).join('')
            : opt('', 'Sin cuentas de WhatsApp activas', true);
        f(box, 'stage').innerHTML = S.stages.map(function (s, i) { return opt(s.id, s.name, i === 0); }).join('');
        f(box, 'agent').innerHTML = opt('', 'Sin asignar', false) + S.agents.map(function (a) { return opt(a.id, a.name, a.id === cfg.meId); }).join('');
        var tpls = cfg.templates || [];
        f(box, 'template').innerHTML = tpls.length ? tpls.map(function (t) { return opt(t.name, t.label || t.name, false); }).join('') : opt('', 'Sin plantillas aprobadas', true);
        box.querySelector('[data-params]').__vals = {};
        box.querySelector('[data-submit]').disabled = !accs.length;
        if (!accs.length) showErr(box, 'No hay cuentas de WhatsApp activas. Configúralas en Integraciones.');
        ncSync(box);
    }
    (function () {
        var box = mdl('nc'); if (!box) return;
        f(box, 'account').addEventListener('change', function () { ncSync(box); showErr(box, ''); });
        f(box, 'template').addEventListener('change', function () { ncSync(box); });
        box.querySelector('[data-params]').addEventListener('input', function (e) {
            var i = e.target.getAttribute('data-param'); var tpl = tplOf(f(box, 'template').value);
            if (i != null && tpl) { box.querySelector('[data-params]').__vals[tpl.name + ':' + i] = e.target.value; }
            ncPreview(box);
        });
        box.addEventListener('input', function (e) { if (e.target.classList) e.target.classList.remove('is-bad'); showErr(box, ''); });
        box.querySelector('[data-submit]').addEventListener('click', function () {
            var btn = this;
            var acc = accountOf(f(box, 'account').value);
            var phone = String(f(box, 'phone').value || '').trim();
            var qr = !!(acc && acc.isQr);
            var text = String(f(box, 'text').value || '').trim();
            var tpl = tplOf(f(box, 'template').value);
            var params = ncParams(box);
            if (!acc) { showErr(box, 'Elige una cuenta de WhatsApp.'); return; }
            if (!phone || phone.replace(/\D/g, '').length < 10) { f(box, 'phone').classList.add('is-bad'); showErr(box, 'Captura un número de WhatsApp de al menos 10 dígitos.'); return; }
            if (qr && !text) { f(box, 'text').classList.add('is-bad'); showErr(box, 'Escribe el primer mensaje: WhatsApp QR no usa plantillas.'); return; }
            if (!qr) {
                if (!tpl) { showErr(box, 'Elige una plantilla aprobada para abrir la conversación.'); return; }
                var miss = tpl.params.filter(function (p, i) { return !String(params[i] || '').trim(); });
                if (miss.length) { showErr(box, 'Completa los parámetros de la plantilla: ' + miss.join(', ') + '.'); return; }
            }
            var stage = stageOf(parseInt(f(box, 'stage').value, 10));
            btn.disabled = true;
            SAP.fetchJson(U.newChat, { method: 'POST', body: {
                account_id: acc.id, contact_phone: phone, name: f(box, 'name').value || null, company: f(box, 'company').value || null,
                pipeline_stage_id: f(box, 'stage').value, assigned_user_id: f(box, 'agent').value || null,
                template_name: qr ? null : tpl.name, text: qr ? text : null, params: qr ? [] : params
            } }).then(function (r) {
                btn.disabled = false;
                if (!r.ok) { showErr(box, errText(r, 'No se pudo iniciar el chat.')); return; }
                closeModal();
                status('Nuevo chat en ' + stage.name + ' por ' + acc.name + ' · ' + acc.label, 'ok');
                refresh(true);
            }).catch(function () { btn.disabled = false; showErr(box, 'Error de red al iniciar el chat.'); });
        });
    })();

    // Convertir en negocio
    function openDeal() {
        var it = S.sel ? itemOf(S.sel) : null;
        if (!it) { status('Abre una tarjeta para convertirla en negocio', 'warn'); return; }
        if (it.hasDeal) { status('Ya tiene el negocio ' + (it.dealFolio || ''), 'info'); return; }
        var box = openModal('deal'); if (!box) return;
        f(box, 'name').value = (it.product || 'Negocio') + ' · ' + (it.company || D(it).disp);
        f(box, 'name').classList.remove('is-bad');
        var pls = cfg.dealPipelines || [];
        f(box, 'pipeline').innerHTML = pls.length ? pls.map(function (p) { return opt(p.id, p.name + (p['default'] ? ' (predeterminado)' : ''), p['default']); }).join('') : opt('', 'Sin embudos de Negocios', true);
        f(box, 'amount').value = it.value != null ? String(it.value) : '';
        box.querySelector('[data-submit]').disabled = !pls.length;
        if (!pls.length) showErr(box, 'No hay embudos de Negocios. Créalos en Pipelines.');
    }
    (function () {
        var box = mdl('deal'); if (!box) return;
        box.addEventListener('input', function (e) { if (e.target.classList) e.target.classList.remove('is-bad'); showErr(box, ''); });
        box.querySelector('[data-submit]').addEventListener('click', function () {
            var btn = this, it = S.sel ? itemOf(S.sel) : null; if (!it) return;
            var name = String(f(box, 'name').value || '').trim();
            if (!name) { f(box, 'name').classList.add('is-bad'); showErr(box, 'El nombre del negocio es obligatorio.'); return; }
            var amt = String(f(box, 'amount').value || '').replace(/[^0-9.]/g, '');
            var url = it.leadId ? U.leadDeal.replace('__ID__', it.leadId) : U.convDeal.replace('__ID__', it.convId);
            var pipeSel = f(box, 'pipeline'); var pipeName = pipeSel.options[pipeSel.selectedIndex] ? pipeSel.options[pipeSel.selectedIndex].text : '';
            btn.disabled = true;
            SAP.fetchJson(url, { method: 'POST', body: { name: name, pipeline_id: pipeSel.value, amount: amt === '' ? null : amt } }).then(function (r) {
                btn.disabled = false;
                if (!r.ok) { showErr(box, errText(r, 'No se pudo crear el negocio.')); return; }
                closeModal();
                var deal = (r.data && r.data.deal) || {};
                var go = r.data && r.data.redirect;
                status('Negocio ' + (deal.folio || '') + ' creado en ' + pipeName + ' y ligado al lead' + (amt !== '' ? ' · valor ' + money(parseFloat(amt)) : ''), 'ok',
                    go ? { actions: [{ label: 'Abrir negocio', onClick: function () { window.location.href = go; } }] } : {});
                refresh(true);
            }).catch(function () { btn.disabled = false; showErr(box, 'Error de red al crear el negocio.'); });
        });
    })();

    // Crear cotización
    function openQuote() {
        var it = S.sel ? itemOf(S.sel) : null;
        if (!it) { status('Abre una tarjeta para crear su cotización', 'warn'); return; }
        var box = openModal('quote'); if (!box) return;
        box.querySelector('[data-qt-company]').textContent = it.company || '—';
        box.querySelector('[data-qt-name]').textContent = D(it).disp;
        // Opciones del diseño: el negocio del lead, «Crear un negocio nuevo con la cotización» (si no tiene uno y hay
        // embudo de Negocios) y «Sin negocio».
        var pls = cfg.dealPipelines || [];
        var canNew = !it.dealId && !it.hasDeal && !!cfg.canEdit && pls.length > 0;
        f(box, 'deal').innerHTML = (it.dealId ? opt(it.dealId, (it.dealFolio || 'Negocio') + (it.product ? ' · ' + it.product : ''), true) : '')
            + (canNew ? opt('nuevo', 'Crear un negocio nuevo con la cotización', true) : '')
            + opt('', 'Sin negocio', !it.dealId && !canNew);
        if (window.SAP && SAP.date && SAP.date.set) SAP.date.set(f(box, 'lead'), '', true);
        f(box, 'vig').value = '30';
        var ok = !!it.customerId;
        box.querySelector('[data-submit]').disabled = !ok;
        if (!ok) showErr(box, 'Para crear una cotización primero agrega al lead como cliente (en la Ficha del lead): así la cotización nace con sus datos ya dados de alta.');
    }
    (function () {
        var box = mdl('quote'); if (!box) return;
        box.querySelector('[data-submit]').addEventListener('click', function () {
            var btn = this, it = S.sel ? itemOf(S.sel) : null; if (!it || !it.customerId) return;
            var go = function (dealId) {
                var qs = 'customer_id=' + encodeURIComponent(it.customerId);
                if (dealId) qs += '&deal_id=' + encodeURIComponent(dealId);
                // Tiempo de entrega y vigencia: prellenan Cotizaciones · Crear (siguen editables ahí).
                var lead = SAP.date && SAP.date.get ? SAP.date.get(f(box, 'lead')) : '', vig = f(box, 'vig').value;
                if (lead) qs += '&delivery_date=' + encodeURIComponent(lead);
                if (vig) qs += '&validity_days=' + encodeURIComponent(vig);
                window.location.href = U.quote + (U.quote.indexOf('?') === -1 ? '?' : '&') + qs;
            };
            var deal = f(box, 'deal').value;
            if (deal !== 'nuevo') { go(deal); return; }
            // «Crear un negocio nuevo con la cotización»: el mismo alta que «Convertir en negocio» (embudo de Negocios
            // predeterminado, nombre y monto del lead) y luego el borrador en Cotizaciones con ese negocio.
            var pls = cfg.dealPipelines || [];
            var pipe = pls.filter(function (p) { return p['default']; })[0] || pls[0];
            var url = it.leadId ? U.leadDeal.replace('__ID__', it.leadId) : U.convDeal.replace('__ID__', it.convId);
            btn.disabled = true;
            SAP.fetchJson(url, { method: 'POST', body: { name: (it.product || 'Negocio') + ' · ' + (it.company || D(it).disp), pipeline_id: pipe ? pipe.id : null, amount: it.value != null ? it.value : null } }).then(function (r) {
                if (!r.ok || !(r.data && r.data.deal && r.data.deal.id)) { btn.disabled = false; showErr(box, errText(r, 'No se pudo crear el negocio.')); return; }
                status('Negocio ' + (r.data.deal.folio || '') + ' creado y ligado al lead · abriendo el borrador en Cotizaciones', 'ok');
                go(r.data.deal.id);
            }).catch(function () { btn.disabled = false; showErr(box, 'Error de red al crear el negocio.'); });
        });
    })();

    // Asignar (menú de la barra de acciones)
    function assign(userId) {
        var it = S.sel ? itemOf(S.sel) : null; if (!it) { status('Abre una tarjeta para asignarla', 'warn'); return; }
        var url, body;
        if (it.leadId) { url = U.leadAssign.replace('__ID__', it.leadId); body = { assigned_to: userId }; }
        else { url = U.convAssign.replace('__ID__', it.convId); body = { assigned_user_id: userId }; }
        SAP.fetchJson(url, { method: 'POST', body: body }).then(function (r) {
            if (!r.ok) { status(errText(r, 'No se pudo asignar.'), 'bad'); return; }
            var ag = userId ? agentOf(userId) : null;
            it.agentId = userId; it.agentName = ag ? ag.name : null;
            render();
            status(ag ? 'Asignado a ' + ag.name + ' · también se reasigna el lead en la Bandeja' : 'Sin responsable · también en la Bandeja', 'ok');
        }).catch(function () { status('Error de red al asignar.', 'bad'); });
    }

    // Configuración
    function openCfg() { openModal('cfg'); }
    (function () {
        var box = mdl('cfg'); if (!box) return;
        box.querySelector('[data-submit]').addEventListener('click', function () {
            var btn = this, v = f(box, 'account').value;
            btn.disabled = true;
            SAP.fetchJson(U.settings, { method: 'POST', body: { whatsapp_account_id: v || null } }).then(function (r) {
                btn.disabled = false;
                if (!r.ok) { showErr(box, errText(r, 'No se pudo guardar la configuración.')); return; }
                (cfg.accounts || []).forEach(function (a) { a.preferred = String(a.id) === String(v); });
                document.querySelectorAll('[data-acct]').forEach(function (p) { var pr = p.querySelector('[data-pref]'); if (pr) pr.hidden = p.getAttribute('data-acct') !== String(v); });
                var acc = accountOf(v);
                closeModal();
                status('Configuración guardada · chats nuevos por ' + (acc ? acc.name + ' · ' + acc.label : 'la primera cuenta activa'), 'ok');
            }).catch(function () { btn.disabled = false; showErr(box, 'Error de red al guardar.'); });
        });
    })();

    // Actualizar
    function refresh(quiet) {
        if (!U.data) return;
        var url = U.data + (cfg.pipelineId ? (U.data.indexOf('?') === -1 ? '?' : '&') + 'pipeline_id=' + cfg.pipelineId : '');
        SAP.fetchJson(url).then(function (r) {
            if (!r.ok || !r.data) { status('No se pudo actualizar el tablero.', 'bad'); return; }
            S.items = r.data.items || []; S.stages = r.data.stages || S.stages; S.agents = r.data.agents || S.agents;
            loadedAt = Date.now();
            if (S.sel && !itemOf(S.sel)) S.sel = null;
            render();
            if (!quiet) status('Tablero actualizado · ' + (SAP.util ? SAP.util.hhmm() : ''), 'ok');
        }).catch(function () { status('Error de red al actualizar.', 'bad'); });
    }

    // Exportar (hoja de Excel con las filas filtradas, columnas de la Lista)
    function exportRows() {
        if (!U.tableExport) { status('Exportar no está disponible.', 'warn'); return; }
        var rows = rowsOf(shown());
        var payload = {
            columns: ['Contacto', 'Empresa', 'Teléfono', 'Correo', 'Etapa', 'Canal', 'Valor', 'Responsable', 'Sin responder', 'Próxima actividad'],
            rows: rows.map(function (it) {
                var d = D(it), ag = it.agentId ? agentOf(it.agentId) : null;
                return [d.disp, it.company || '', it.phone || '', it.email || '', stageOf(it.stageId).name, ch(it).full, it.value != null ? it.value : '',
                    ag ? ag.name : (it.agentName || 'Sin asignar'), d.unans != null ? ago(d.unans) : '', it.task ? it.task.label + ' · ' + it.task.t : ''];
            })
        };
        var form = document.createElement('form');
        form.method = 'POST'; form.action = U.tableExport; form.style.display = 'none';
        [['_token', SAP.util ? SAP.util.csrf() : ''], ['title', 'Embudo de Venta'], ['payload', JSON.stringify(payload)]].forEach(function (p) {
            var i = document.createElement('input'); i.type = 'hidden'; i.name = p[0]; i.value = p[1]; form.appendChild(i);
        });
        document.body.appendChild(form); form.submit(); form.remove();
        status('Exportando ' + plural(rows.length, 'contacto filtrado', 'contactos filtrados') + ' a Excel', 'ok');
    }

    // ---------- barra de acciones ----------
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        if (id === 'back' && (closeModal() || closeLead())) { e.preventDefault(); return; }
        switch (id) {
            case 'new-chat': openNewChat(); break;
            case 'quote': openQuote(); break;
            case 'deal': openDeal(); break;
            case 'assign':
                if (e.detail.menuId != null) assign(e.detail.menuId === 'none' ? null : parseInt(e.detail.menuId, 10));
                break;
            case 'settings': openCfg(); break;
            case 'refresh': refresh(false); break;
            case 'export': exportRows(); break;
            case 'print': window.print(); break;
            default: return;
        }
        e.preventDefault();
    });

    // ---------- filtros de la barra ----------
    var qIn = root.querySelector('[data-q]');
    if (qIn) qIn.addEventListener('input', function () { S.q = qIn.value; render(); });
    var agIn = root.querySelector('[data-agent]');
    if (agIn) agIn.addEventListener('change', function () { S.agentF = agIn.value; render(); });
    var soIn = root.querySelector('[data-sort]');
    if (soIn) soIn.addEventListener('change', function () { S.sort = soIn.value; render(); });
    root.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function () { S.view = b.getAttribute('data-view'); render(); }); });
    var pipeIn = root.querySelector('[data-pipeline]');
    if (pipeIn) pipeIn.addEventListener('change', function () {
        if (!pipeIn.value) return;
        window.location.href = U.index + (U.index.indexOf('?') === -1 ? '?' : '&') + 'pipeline_id=' + encodeURIComponent(pipeIn.value);
    });

    render();
    if (SAP.statusHint) SAP.statusHint('Embudo «' + (cfg.pipelineName || '—') + '» · ' + plural(S.items.length, 'contacto', 'contactos') + ' · arrastra una tarjeta para cambiarla de etapa');

    // ?open_conversation= / ?lead= (p. ej. desde Negocios): abre la Ficha del lead de esa tarjeta.
    (function () {
        var p = new URLSearchParams(window.location.search);
        var conv = p.get('open_conversation'), lead = p.get('lead');
        var it = null;
        if (conv) it = S.items.filter(function (x) { return String(x.convId) === conv; })[0];
        if (!it && lead) it = S.items.filter(function (x) { return String(x.leadId) === lead; })[0];
        if (it) openCard(it.key);
    })();
})();
