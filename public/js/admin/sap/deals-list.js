/*
 * Negocios v2 — Vista general (Negocios-vista.dc.html): Kanban / Lista (hoja ALV, SAP.Grid) / Pronóstico,
 * filtros, indicadores, barra de lote, panel lateral y acciones de la barra SAP.
 * Datos: GET deals-v2.data (todo el pipeline, abiertos y cerrados). Filtros e indicadores de la selección
 * se calculan aquí con las mismas reglas que ListController::kpis().
 * Usa: DealsV2.openClose (deals-close.js), DealsV2.openTaskDialog (FICHA), DealsV2.openDelete y
 * DealsV2.openExport (DEL) si están cargados.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-deals-list]');
    if (!root) return;
    var SAP = window.SAP = window.SAP || {};
    var DV = window.DealsV2 = window.DealsV2 || {};
    var cfg = JSON.parse(root.querySelector('[data-deals-config]').textContent);
    var U = cfg.urls;

    // ── Utilidades ─────────────────────────────────────────────────────────
    var $ = function (s, c) { return (c || document).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function norm(s) { return String(s == null ? '' : s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function svg(d, w, sw) { return '<svg width="' + (w || 14) + '" height="' + (w || 14) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>'; }
    function tpl(u, id) { return u ? u.replace('__ID__', id) : null; }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function fetchJson(url, opts) { return SAP.fetchJson(url, opts); }
    function go(url) { if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }

    var IC = {
        back: 'm12 19-7-7 7-7M19 12H5', plus: 'M5 12h14M12 5v14',
        quote: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        won: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM9 12l2 2 4-4',
        lost: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        tag: 'M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42zM7.5 8a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1Z',
        download: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3',
        refresh: 'M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8M21 3v5h-5M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16M8 16H3v5',
        print: 'M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z',
        kanban: 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM8 7v7M12 7v4M16 7v9',
        list: 'M3 12h.01M3 18h.01M3 6h.01M8 12h13M8 18h13M8 6h13',
        chart: 'M22 7l-8.5 8.5-5-5L2 17M16 7h6v6',
        alert: 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        clock: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 6v6l4 2',
        cal: 'M8 2v4M16 2v4M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM3 10h18',
        task: 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM9 12l2 2 4-4',
        noTask: 'M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM12 8v4M12 16h.01',
        phone: 'M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z',
        mail: 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM22 6l-10 7L2 6',
        chat: 'M7.9 20A9 9 0 1 0 4 16.1L2 22Z',
        doc: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8'
    };
    // Íconos del diseño en la barra de acciones (la capa compartida no los tiene todos todavía).
    var BAR_ICONS = { 'new-deal': IC.plus, quote: IC.quote, won: IC.won, lost: IC.lost, tags: IC.tag, export: IC.download, refresh: IC.refresh, print: IC.print, 'view-kanban': IC.kanban, 'view-lista': IC.list, 'view-pronostico': IC.chart };
    Object.keys(BAR_ICONS).forEach(function (id) {
        $$('[data-sap-action="' + id + '"] svg path').forEach(function (p) { p.setAttribute('d', BAR_ICONS[id]); });
    });

    var MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    var MESL = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    var AV = [['#ffedd5', '#9a3412'], ['#dbeafe', '#1e40af'], ['#dcfce7', '#166534'], ['#ede9fe', '#5b21b6'], ['#fce7f3', '#9d174d'], ['#e0f2fe', '#075985']];
    var fmtInt = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 });
    var fmt2 = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function money(n) { return n == null ? 'Sin monto' : '$' + fmtInt.format(Math.round(n)); }
    function money2(n, cur) { return n == null ? 'Sin monto' : '$' + fmt2.format(n) + ' ' + (cur || 'MXN'); }
    function plural(n, a, b) { return fmtInt.format(n) + ' ' + (n === 1 ? a : b); }
    function toD(s) { var p = String(s).slice(0, 10).split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
    function diffD(a, b) { return Math.round((toD(a) - toD(b)) / 86400000); }
    function yearOf(s) { return String(s).slice(0, 4); }
    function fd(s) { if (!s) return '—'; var p = String(s).slice(0, 10).split('-'); return (+p[2]) + ' ' + MES[+p[1] - 1] + (p[0] !== yearOf(TODAY()) ? ' ' + p[0] : ''); }
    function fds(s) { if (!s) return '—'; var p = String(s).slice(0, 10).split('-'); return (+p[2]) + ' ' + MES[+p[1] - 1] + (p[0] !== yearOf(TODAY()) ? ' ’' + p[0].slice(2) : ''); }
    function fdl(s) { if (!s) return '—'; var p = String(s).slice(0, 10).split('-'); return (+p[2]) + ' ' + MES[+p[1] - 1] + ' ' + p[0]; }
    function hhmm(s) { return s && s.length > 15 ? s.slice(11, 16) : ''; }
    function amt(d) { return d && +d.amount > 0 ? +d.amount : null; }
    function avColors(id) { return AV[(+id || 0) % AV.length]; }

    // ── Estado ─────────────────────────────────────────────────────────────
    var data = null;
    var S = {
        view: cfg.view || 'kanban', pipelineId: cfg.pipelineId, q: '',
        chips: { mine: false, stalled: false, month: false },
        fl: { owner: '', tag: '', from: '', to: '', min: '', max: '' }, adv: false,
        sel: {}, openId: null, dtab: 'detalle', summary: null,
        group: true, withClosed: false, drag: null, hot: null, last: null
    };
    function TODAY() { return data ? data.today : new Date().toISOString().slice(0, 10); }
    function thisMonth() { return TODAY().slice(0, 7); }
    function warnDays() { return Math.max(1, Math.round((data ? data.stalled_days : 14) / 2)); }
    function health(d) { if (d.status !== 'open') return 'neutral'; if (d.stalled) return 'bad'; return d.days_in_stage >= warnDays() ? 'warn' : 'good'; }
    function stages() { return data ? data.stages : []; }
    function openStages() { return stages().filter(function (s) { return !s.is_won && !s.is_lost; }); }
    function stageById(id) { return stages().filter(function (s) { return s.id === +id; })[0] || null; }
    function dealById(id) { return data ? data.deals.filter(function (d) { return d.id === +id; })[0] || null : null; }
    function due(s) {
        var k = diffD(s, TODAY());
        if (k < 0) return { txt: 'Vencida · ' + fd(s), tone: 'bad' };
        if (k === 0) return { txt: 'Hoy', tone: 'warn' };
        if (k === 1) return { txt: 'Mañana', tone: 'text' };
        return { txt: fd(s), tone: 'text' };
    }

    // ── Filtros ────────────────────────────────────────────────────────────
    function advN() { return Object.keys(S.fl).filter(function (k) { return S.fl[k] !== ''; }).length; }
    function match(d, skip) {
        if (S.q) {
            var h = norm([d.name, d.folio, d.customer, d.contact].join(' '));
            if (h.indexOf(norm(S.q).trim()) < 0) return false;
        }
        var fl = S.fl;
        if (fl.owner && String(d.owner_id) !== fl.owner) return false;
        if (fl.tag && !(d.tags || []).some(function (t) { return String(t.id) === fl.tag; })) return false;
        if (fl.from && (!d.expected_close_date || d.expected_close_date < fl.from)) return false;
        if (fl.to && (!d.expected_close_date || d.expected_close_date > fl.to)) return false;
        if (fl.min !== '' && (amt(d) || 0) < Number(fl.min)) return false;
        if (fl.max !== '' && (amt(d) || 0) > Number(fl.max)) return false;
        if (skip !== 'mine' && S.chips.mine && d.owner_id !== cfg.meId) return false;
        if (skip !== 'stalled' && S.chips.stalled && !(d.status === 'open' && d.stalled)) return false;
        if (skip !== 'month' && S.chips.month && !(d.expected_close_date && d.expected_close_date.slice(0, 7) === thisMonth())) return false;
        return true;
    }
    function anyFilter() { return !!S.q || advN() > 0 || S.chips.mine || S.chips.stalled || S.chips.month; }
    function fAll() { return data ? data.deals.filter(function (d) { return match(d); }) : []; }
    function sumA(L) { return L.reduce(function (s, d) { return s + (amt(d) || 0); }, 0); }
    function sumW(L) { return L.reduce(function (s, d) { return s + (d.status === 'open' ? (+d.weighted || 0) : 0); }, 0); }
    function selIds() {
        return Object.keys(S.sel).filter(function (k) { return S.sel[k]; }).map(Number)
            .filter(function (id) { var d = dealById(id); return d && d.status === 'open'; });
    }
    function target() {
        var ids = selIds();
        if (ids.length) return ids;
        var od = S.openId ? dealById(S.openId) : null;
        return od && od.status === 'open' ? [od.id] : [];
    }

    // ── Carga ──────────────────────────────────────────────────────────────
    function load(keepMsg) {
        var url = U.data + (S.pipelineId ? '?pipeline_id=' + S.pipelineId : '');
        return fetchJson(url).then(function (res) {
            if (!res.ok || !res.data) { status('No se pudieron cargar los negocios (' + res.status + ').', 'bad'); return false; }
            data = res.data;
            if (data.pipeline) S.pipelineId = data.pipeline.id;
            Object.keys(S.sel).forEach(function (id) { if (!dealById(id) || dealById(id).status !== 'open') delete S.sel[id]; });
            if (S.openId && !dealById(S.openId)) closeDrawer(true);
            fillOptions();
            syncNewHref();
            if (!keepMsg) SAP.statusHint && SAP.statusHint((data.pipeline ? data.pipeline.name : 'Negocios') + ' · arrastra una tarjeta a otra etapa o haz clic en ella para ver su resumen');
            render();
            if (S.openId) refreshSummary();
            return true;
        });
    }

    function fillOptions() {
        var sel = $('[data-pipeline]', root);
        sel.innerHTML = data.pipelines.length ? data.pipelines.map(function (p) {
            return '<option value="' + p.id + '"' + (data.pipeline && p.id === data.pipeline.id ? ' selected' : '') + '>' + esc(p.name + (p.is_default ? ' (predeterminado)' : '')) + '</option>';
        }).join('') : '<option value="">Sin pipelines de negocios</option>';
        var owners = data.owners.map(function (o) { return '<option value="' + o.id + '">' + esc(o.name) + '</option>'; }).join('');
        var ow = $('[data-fl="owner"]', root); ow.innerHTML = '<option value="">Todos los responsables</option>' + owners; ow.value = S.fl.owner;
        var tg = $('[data-fl="tag"]', root);
        tg.innerHTML = '<option value="">Todas las etiquetas</option>' + data.tags.map(function (t) { return '<option value="' + t.id + '">' + esc(t.name) + '</option>'; }).join('');
        tg.value = S.fl.tag;
        var bs = $('[data-b-stage]', root);
        if (bs) bs.innerHTML = '<option value="">Mover a etapa…</option>' + openStages().map(function (s) { return '<option value="' + s.id + '">' + esc(s.name + ' · ' + s.probability + ' %') + '</option>'; }).join('');
        var bo = $('[data-b-owner]', root);
        if (bo) bo.innerHTML = '<option value="">Asignar responsable…</option>' + owners;
    }

    function syncNewHref() {
        var b = $('[data-sap-action="new-deal"]');
        if (b) {
            var base = U.create + (U.create.indexOf('?') >= 0 ? '&' : '?') + 'pipeline_id=' + (S.pipelineId || '');
            b.setAttribute('data-sap-href', base);
        }
    }

    function syncUrl() {
        if (!window.history || !history.replaceState) return;
        var p = new URLSearchParams();
        if (S.pipelineId) p.set('pipeline_id', S.pipelineId);
        if (S.view !== 'kanban') p.set('vista', S.view);
        if (S.openId) p.set('deal', S.openId);
        var qs = p.toString();
        history.replaceState(null, '', U.index + (qs ? '?' + qs : ''));
        if (SAP.statusMeta) SAP.statusMeta('?' + (qs || ''));
    }

    // ── Render general ─────────────────────────────────────────────────────
    function render() {
        if (!data) return;
        var all = fAll();
        var open = all.filter(function (d) { return d.status === 'open'; });
        var hasStages = stages().length > 0;
        $('[data-count]', root).textContent = plural(open.length, 'abierto', 'abiertos') + ' de ' +
            plural(data.deals.filter(function (d) { return d.status === 'open'; }).length, 'negocio', 'negocios') + ' · actualizado ' + data.generated_at;
        renderChips();
        renderKpis(all);
        $('[data-empty-stages]', root).hidden = hasStages;
        $('[data-board]', root).hidden = !(hasStages && S.view === 'kanban');
        $('[data-list]', root).hidden = !(hasStages && S.view === 'lista');
        $('[data-fc]', root).hidden = !(hasStages && S.view === 'pronostico');
        $('[data-sel-all]', root).hidden = !(hasStages && S.view !== 'pronostico');
        var visAll = open.length > 0 && open.every(function (d) { return S.sel[d.id]; });
        $('[data-sel-all-t]', root).textContent = visAll ? 'Quitar selección' : 'Seleccionar visibles';
        if (hasStages && S.view === 'kanban') renderKanban(all);
        if (hasStages && S.view === 'lista') renderList();
        if (hasStages && S.view === 'pronostico') renderForecast(all);
        renderViews();
        renderBulk();
        renderActions();
        if (S.openId) renderDrawer();
        syncUrl();
        sizeBoard();
    }

    function renderViews() {
        ['kanban', 'lista', 'pronostico'].forEach(function (v) {
            var b = $('[data-sap-action="view-' + v + '"]');
            if (b) b.setAttribute('aria-checked', S.view === v ? 'true' : 'false');
        });
    }

    function renderActions() {
        if (!SAP.actions) return;
        var t = target();
        var one = t.length === 1 ? dealById(t[0]) : null;
        SAP.actions.setEnabled('new-deal', stages().length > 0);
        SAP.actions.setEnabled('quote', !!one);
        SAP.actions.setEnabled('won', t.length > 0);
        SAP.actions.setEnabled('lost', t.length > 0);
        var tip = function (id, txt) { $$('[data-sap-action="' + id + '"]').forEach(function (b) { b.setAttribute('data-sap-tip', txt); }); };
        var tgtTxt = t.length ? (t.length === 1 ? dealById(t[0]).folio : plural(t.length, 'negocio seleccionado', 'negocios seleccionados')) : '';
        tip('quote', one ? 'Crear cotización para ' + one.folio : 'Selecciona un solo negocio abierto');
        tip('won', t.length ? 'Marcar como ganado: ' + tgtTxt : 'Selecciona negocios o abre uno');
        tip('lost', t.length ? 'Marcar como perdido: ' + tgtTxt : 'Selecciona negocios o abre uno');
    }

    function renderChips() {
        var CH = { mine: function (d) { return d.owner_id === cfg.meId; }, stalled: function (d) { return d.stalled; }, month: function (d) { return d.expected_close_date && d.expected_close_date.slice(0, 7) === thisMonth(); } };
        Object.keys(CH).forEach(function (k) {
            var n = data.deals.filter(function (d) { return d.status === 'open' && match(d, k) && CH[k](d); }).length;
            var b = $('[data-chip="' + k + '"]', root);
            b.setAttribute('aria-pressed', S.chips[k] ? 'true' : 'false');
            var c = $('[data-chip-n="' + k + '"]', root);
            c.textContent = fmtInt.format(n);
            c.classList.toggle('is-bad', k === 'stalled' && n > 0);
        });
        var an = advN();
        var advB = $('[data-adv-n]', root); advB.hidden = !an; advB.textContent = an;
        $('[data-adv]', root).hidden = !S.adv;
        $('[data-adv-toggle]', root).setAttribute('aria-expanded', S.adv ? 'true' : 'false');
        $('[data-clear-all]', root).hidden = !anyFilter();
    }

    // ── Indicadores (7) ────────────────────────────────────────────────────
    function kpis(all) {
        var open = all.filter(function (d) { return d.status === 'open'; });
        var withA = open.filter(function (d) { return amt(d) != null; });
        var won = all.filter(function (d) { return d.status === 'won'; });
        var lost = all.filter(function (d) { return d.status === 'lost'; });
        var wonM = won.filter(function (d) { return d.closed_at && d.closed_at.slice(0, 7) === thisMonth(); });
        var openVal = sumA(open);
        return {
            open: open.length, noAmount: open.length - withA.length, openVal: openVal, weighted: sumW(open),
            avg: withA.length ? openVal / withA.length : null, wonM: sumA(wonM), wonMn: wonM.length,
            won: won.length, lost: lost.length, rate: won.length + lost.length ? Math.round(won.length / (won.length + lost.length) * 100) : 0,
            stalled: open.filter(function (d) { return d.stalled; }).length
        };
    }
    function renderKpis(all) {
        var k = kpis(all);
        var mon = MES[+thisMonth().slice(5, 7) - 1];
        var M = [
            { l: 'Abiertos', v: fmtInt.format(k.open), s: plural(k.noAmount, 'sin monto', 'sin monto') },
            { l: 'Valor abierto', v: money(k.openVal), s: 'suma de montos' },
            { l: 'Pipeline ponderado', v: money(k.weighted), s: 'monto × probabilidad', cls: 'is-acc' },
            { l: 'Ticket promedio', v: k.avg == null ? '—' : money(k.avg), s: 'de negocios abiertos' },
            { l: 'Ganados en ' + mon + '.', v: money(k.wonM), s: plural(k.wonMn, 'negocio', 'negocios') + ' · ', cls: 'is-ok', act: 'Ver', run: 'won' },
            { l: 'Tasa de cierre', v: k.rate + ' %', s: k.won + ' ganados / ' + k.lost + ' perdidos' },
            { l: 'Estancados', v: fmtInt.format(k.stalled), s: data.stalled_days + '+ días sin mover' + (k.stalled > 0 || S.chips.stalled ? ' · ' : ''), cls: k.stalled ? 'is-bad' : '', act: k.stalled > 0 || S.chips.stalled ? (S.chips.stalled ? 'Quitar' : 'Filtrar') : '', run: 'stalled' }
        ];
        $('[data-kpis]', root).innerHTML = M.map(function (m) {
            return '<div class="dv2-kpi"><span class="dv2-kpi__l">' + esc(m.l) + '</span><span class="dv2-kpi__v ' + (m.cls || '') + '">' + esc(m.v) + '</span>' +
                '<span class="dv2-kpi__s">' + esc(m.s) + (m.act ? '<button type="button" class="dv2-kpi__a" data-kpi-run="' + m.run + '">' + esc(m.act) + '</button>' : '') + '</span></div>';
        }).join('');
    }

    // ── Kanban ─────────────────────────────────────────────────────────────
    function renderKanban(all) {
        var open = all.filter(function (d) { return d.status === 'open'; });
        var html = openStages().map(function (s) {
            var L = open.filter(function (d) { return d.stage_id === s.id; });
            var bad = L.filter(function (d) { return d.stalled; }).length;
            var ratio = L.length ? bad / L.length : 0;
            var hh = !L.length ? ['Sin negocios', 'neu'] : (ratio >= 0.5 ? ['En riesgo', 'bad'] : (bad || L.some(function (d) { return d.days_in_stage >= warnDays(); }) ? ['Atención', 'warn'] : ['Saludable', 'ok']));
            var allIn = data.deals.filter(function (d) { return d.status === 'open' && d.stage_id === s.id; }).length;
            var over = s.wip_limit && allIn > s.wip_limit;
            var isHot = S.hot === s.id;
            var wipPct = s.wip_limit ? Math.min(100, Math.round(allIn / s.wip_limit * 100)) : 0;
            var wipBar = over ? '#dc2626' : (allIn === s.wip_limit ? '#f59e0b' : '#16a34a');
            return '<section class="dv2-col' + (isHot ? ' is-hot' : '') + '" data-drop="' + s.id + '" aria-label="' + esc('Etapa ' + s.name + ', ' + plural(L.length, 'negocio', 'negocios') + ', ' + money(sumA(L))) + '">' +
                '<div class="dv2-col__head">' +
                '<div class="dv2-col__r"><h2 class="dv2-col__n">' + esc(s.name) + '</h2><span class="dv2-col__cnt">' + L.length + '</span><span class="dv2-col__p" title="Probabilidad de la etapa">' + s.probability + ' %</span></div>' +
                '<div class="dv2-col__r dv2-col__r--base"><span class="dv2-col__tot">' + money(sumA(L)) + '</span><span class="dv2-col__wt">pond. ' + money(sumW(L)) + '</span></div>' +
                '<div class="dv2-col__r dv2-col__r--h"><span class="dv2-health dv2-tone-' + hh[1] + '"><span class="dv2-health__dot dv2-chip__dot"></span>' + hh[0] + '</span>' +
                '<span class="dv2-col__wip' + (over ? ' is-over' : '') + '">' + (s.wip_limit ? 'WIP ' + allIn + '/' + s.wip_limit + (over ? ' · rebasado' : '') : 'Sin límite WIP') + '</span></div>' +
                (s.wip_limit ? '<div class="dv2-wipbar" aria-hidden="true"><div class="dv2-wipbar__f" style="width:' + wipPct + '%;background:' + wipBar + '"></div></div>' : '') +
                '</div><div class="dv2-col__body scroll">' + L.map(card).join('') +
                (!L.length ? '<div class="dv2-col__empty">' + (isHot ? 'Suelta aquí' : (allIn ? 'Ningún negocio coincide con los filtros' : 'Sin negocios en esta etapa')) + '</div>' : '') +
                '</div></section>';
        }).join('');
        var ends = ['won', 'lost'].map(function (kind) {
            var s = stages().filter(function (x) { return kind === 'won' ? x.is_won : x.is_lost; })[0];
            if (!s) return '';
            var L = all.filter(function (d) { return d.status === kind && d.stage_id === s.id; })
                .sort(function (a, b) { return String(b.closed_at || '').localeCompare(String(a.closed_at || '')); });
            var M = L.filter(function (d) { return d.closed_at && d.closed_at.slice(0, 7) === thisMonth(); });
            var isHot = S.hot === s.id;
            var mon = MESL[+thisMonth().slice(5, 7) - 1];
            return '<section class="dv2-end is-' + kind + (isHot ? ' is-hot' : '') + '" data-drop="' + s.id + '" data-drop-kind="' + kind + '" aria-label="' + esc('Zona para soltar: ' + s.name) + '">' +
                '<div class="dv2-end__zone"><span class="dv2-end__ic">' + svg(kind === 'won' ? IC.won : IC.lost, 22) + '</span>' +
                '<h2 class="dv2-end__n">' + esc(s.name) + '</h2><span class="dv2-end__sum">' + money(sumA(M)) + '</span>' +
                '<span class="dv2-end__sub">' + plural(M.length, 'negocio', 'negocios') + ' en ' + mon + '</span>' +
                '<span class="dv2-end__hint">' + (isHot ? (kind === 'won' ? 'Suelta para marcarlo como ganado' : 'Suelta y escribe el motivo') : (kind === 'won' ? 'Arrastra aquí para cerrarlo como ganado' : 'Arrastra aquí; te pedirá el motivo')) + '</span></div>' +
                (L.length ? '<div class="dv2-end__list scroll">' + L.map(function (d) {
                    return '<button type="button" class="dv2-mini" draggable="' + (cfg.canEdit ? 'true' : 'false') + '" data-deal="' + d.id + '" data-open="' + d.id + '" title="' + esc(d.folio + ' · ' + d.name + (d.lost_reason ? ' · motivo: ' + d.lost_reason : '')) + '">' +
                        '<span class="dv2-mini__f">' + esc(d.folio) + ' · ' + esc(fd(d.closed_at)) + '</span><span class="dv2-mini__n clamp2">' + esc(d.name) + '</span><span class="dv2-mini__a">' + esc(money(amt(d))) + '</span></button>';
                }).join('') + '</div>' : '') + '</section>';
        }).join('');
        $('[data-board]', root).innerHTML = html + (ends ? '<div class="dv2-ends">' + ends + '</div>' : '');
    }

    function card(d) {
        var h = health(d);
        var nt = d.next_task;
        var du = nt && nt.due_at ? due(nt.due_at) : null;
        var a = amt(d);
        var past = d.expected_close_date && d.expected_close_date < TODAY();
        var av = avColors(d.owner_id);
        var flag = h === 'bad' ? 'Estancado: ' + d.days_in_stage + ' días sin moverse' : 'Atención: ' + d.days_in_stage + ' días en la etapa';
        var days = h === 'bad' ? 'Estancado · ' + d.days_in_stage + ' d' : (h === 'warn' ? 'Atención · ' + d.days_in_stage + ' d' : (d.days_in_stage === 0 ? 'Entró hoy' : d.days_in_stage + ' d en etapa'));
        var taskTxt = nt ? (du ? du.txt + ' · ' : '') + nt.title : 'Sin próxima tarea';
        var taskCls = !nt ? 'is-t-warn is-b' : (du && du.tone === 'bad' ? 'is-t-bad is-b' : (du && du.tone === 'warn' ? 'is-t-warn is-b' : 'is-t-text'));
        var qa = [];
        qa.push(d.contact_phone ? '<a class="dv2-qbtn" href="tel:' + esc(String(d.contact_phone).replace(/[^\d+]/g, '')) + '" aria-label="Llamar" title="Llamar · ' + esc(d.contact_phone) + '">' + svg(IC.phone) + '</a>'
            : '<button type="button" class="dv2-qbtn" data-qa="nophone" data-id="' + d.id + '" aria-label="Llamar" title="Llamar">' + svg(IC.phone) + '</button>');
        qa.push(d.contact_email ? '<a class="dv2-qbtn" href="mailto:' + esc(d.contact_email) + '" aria-label="Correo" title="Correo · ' + esc(d.contact_email) + '">' + svg(IC.mail) + '</a>'
            : '<button type="button" class="dv2-qbtn" data-qa="nomail" data-id="' + d.id + '" aria-label="Correo" title="Correo">' + svg(IC.mail) + '</button>');
        if (cfg.canEdit) qa.push('<button type="button" class="dv2-qbtn" data-qa="task" data-id="' + d.id + '" aria-label="Agendar tarea" title="Agendar tarea">' + svg(IC.cal) + '</button>');
        if (U.whatsapp) qa.push('<button type="button" class="dv2-qbtn" data-qa="wa" data-id="' + d.id + '" aria-label="WhatsApp" title="WhatsApp">' + svg(IC.chat) + '</button>');
        return '<article class="dv2-kcard' + (S.sel[d.id] ? ' is-sel' : '') + (S.openId === d.id ? ' is-open' : '') + (S.drag === d.id ? ' is-drag' : '') + '" draggable="' + (cfg.canEdit ? 'true' : 'false') + '" data-deal="' + d.id + '" aria-label="' + esc(d.folio + ', ' + d.name + ', ' + d.customer + ', ' + money(a) + ', ' + d.stage + (h === 'bad' ? ', estancado' : '')) + '">' +
            '<div class="dv2-kcard__top"><input type="checkbox" class="dv2-kcard__cb" data-sel="' + d.id + '"' + (S.sel[d.id] ? ' checked' : '') + ' aria-label="Seleccionar ' + esc(d.folio) + '">' +
            '<span class="dv2-kcard__f">' + esc(d.folio) + '</span>' +
            (h === 'bad' || h === 'warn' ? '<span role="img" class="dv2-flag is-' + h + '" aria-label="' + esc(flag) + '" title="' + esc(flag) + '">' + svg(IC.alert, 11, 2.6) + '</span>' : '') +
            '<span class="dv2-av" style="background:' + av[0] + ';color:' + av[1] + '" title="Responsable: ' + esc(d.owner || 'Sin responsable') + '" aria-label="Responsable: ' + esc(d.owner || 'Sin responsable') + '">' + esc(d.owner_initials || '—') + '</span></div>' +
            '<button type="button" class="dv2-kcard__open" data-open="' + d.id + '" aria-label="Abrir resumen de ' + esc(d.folio) + '">' +
            '<span class="dv2-kcard__n clamp2">' + esc(d.name) + '</span><span class="dv2-kcard__co">' + esc(d.customer || '—') + '</span>' +
            '<span class="dv2-kcard__amts"><span class="dv2-kcard__amt' + (a == null ? ' is-warn' : '') + '">' + money(a) + '</span><span class="dv2-pill" title="Probabilidad de la etapa">' + d.probability + ' %</span>' +
            '<span class="dv2-kcard__wt">' + (a == null ? 'falta monto' : 'pond. ' + money(d.weighted)) + '</span></span></button>' +
            (d.tags && d.tags.length ? '<div class="dv2-tags">' + d.tags.map(function (g) { return '<span class="dv2-tag"><span class="dv2-tag__dot" style="background:' + esc(g.color || '#6b7280') + '"></span>' + esc(g.name) + '</span>'; }).join('') + '</div>' : '') +
            '<div class="dv2-kcard__foot">' +
            '<div class="dv2-kcard__line ' + (h === 'bad' ? 'is-t-bad is-b' : (h === 'warn' ? 'is-t-warn is-b' : '')) + '">' + svg(IC.clock, 12, 2.2) + '<span>' + esc(days) + '</span>' +
            '<span class="dv2-kcard__close' + (past ? ' is-t-bad' : '') + '">' + (d.expected_close_date ? (past ? 'Vencido ' : 'Cierre ') + esc(fds(d.expected_close_date)) : 'Sin cierre') + '</span></div>' +
            '<div class="dv2-kcard__line ' + taskCls + '">' + svg(nt ? IC.task : IC.noTask, 12, 2.2) + '<span class="dv2-ell">' + esc(taskTxt) + '</span></div></div>' +
            '<div class="dv2-qa">' + qa.join('') + '</div></article>';
    }

    // Arrastrar y soltar (nativo, como el diseño).
    var board = $('[data-board]', root);
    board.addEventListener('dragstart', function (e) {
        var c = e.target.closest('[data-deal]');
        if (!c || !cfg.canEdit) return;
        S.drag = +c.getAttribute('data-deal');
        try { e.dataTransfer.setData('text/plain', String(S.drag)); e.dataTransfer.effectAllowed = 'move'; } catch (x) { /* nada */ }
        setTimeout(function () { c.classList.add('is-drag'); }, 0);
    });
    board.addEventListener('dragend', function () { S.drag = null; setHot(null); $$('.is-drag', board).forEach(function (x) { x.classList.remove('is-drag'); }); });
    board.addEventListener('dragover', function (e) {
        var z = e.target.closest('[data-drop]');
        if (!z || !S.drag) return;
        e.preventDefault();
        try { e.dataTransfer.dropEffect = 'move'; } catch (x) { /* nada */ }
        setHot(+z.getAttribute('data-drop'));
    });
    board.addEventListener('dragleave', function (e) { if (!board.contains(e.relatedTarget)) setHot(null); });
    board.addEventListener('drop', function (e) {
        var z = e.target.closest('[data-drop]');
        if (!z) return;
        e.preventDefault();
        var id = S.drag;
        if (!id) { try { id = +e.dataTransfer.getData('text/plain'); } catch (x) { id = null; } }
        S.drag = null; setHot(null);
        if (id) moveTo([id], +z.getAttribute('data-drop'));
    });
    function setHot(id) {
        if (S.hot === id) return;
        S.hot = id;
        $$('[data-drop]', board).forEach(function (z) {
            var on = +z.getAttribute('data-drop') === id;
            z.classList.toggle('is-hot', on);
            var hint = z.querySelector('.dv2-end__hint');
            if (hint) { var k = z.getAttribute('data-drop-kind'); hint.textContent = on ? (k === 'won' ? 'Suelta para marcarlo como ganado' : 'Suelta y escribe el motivo') : (k === 'won' ? 'Arrastra aquí para cerrarlo como ganado' : 'Arrastra aquí; te pedirá el motivo'); }
            var em = z.querySelector('.dv2-col__empty');
            if (em && on) em.textContent = 'Suelta aquí';
        });
    }

    root.addEventListener('click', function (e) {
        var t;
        if ((t = e.target.closest('[data-sel]'))) { toggleSel(+t.getAttribute('data-sel')); return; }
        if ((t = e.target.closest('[data-qa]'))) { quick(t.getAttribute('data-qa'), +t.getAttribute('data-id')); return; }
        if ((t = e.target.closest('[data-open]'))) { openDrawer(+t.getAttribute('data-open')); return; }
        if ((t = e.target.closest('[data-kpi-run]'))) {
            if (t.getAttribute('data-kpi-run') === 'won') { S.view = 'lista'; S.withClosed = true; S.group = true; $('[data-with-closed]', root).checked = true; $('[data-group]', root).checked = true; status('Lista con ganados y perdidos', 'info'); }
            else { S.chips.stalled = !S.chips.stalled; }
            clearSel(true); render(); return;
        }
        if ((t = e.target.closest('[data-chip]'))) {
            var k = t.getAttribute('data-chip'); var on = !S.chips[k]; S.chips[k] = on;
            status((on ? 'Filtro rápido: ' : 'Quitado: ') + t.childNodes[1].textContent.trim(), 'info'); render(); return;
        }
        if (e.target.closest('[data-adv-toggle]')) { S.adv = !S.adv; renderChips(); return; }
        if (e.target.closest('[data-clear-adv]')) { S.fl = { owner: '', tag: '', from: '', to: '', min: '', max: '' }; $$('[data-fl]', root).forEach(function (f) { f.value = ''; }); render(); return; }
        if (e.target.closest('[data-clear-all]') || e.target.closest('[data-clear-all-2]')) { clearAll(); return; }
        if (e.target.closest('[data-sel-all]')) { selectVisible(); return; }
        if (e.target.closest('[data-config-stages]')) { var u = tpl(U.pipelineEdit, S.pipelineId) || U.pipelines; if (u) go(u); return; }
    });
    root.addEventListener('change', function (e) {
        var t = e.target;
        if (t.matches('[data-pipeline]')) {
            S.pipelineId = +t.value || null; S.sel = {}; S.last = null; closeDrawer(true);
            load().then(function (ok) { if (ok && data.pipeline) status('Pipeline: ' + data.pipeline.name + (stages().length ? '' : ' · sin etapas configuradas'), stages().length ? 'info' : 'warn'); });
            return;
        }
        if (t.matches('[data-fl]')) { S.fl[t.getAttribute('data-fl')] = t.value; render(); return; }
        if (t.matches('[data-group]')) { S.group = t.checked; render(); return; }
        if (t.matches('[data-with-closed]')) { S.withClosed = t.checked; render(); return; }
        if (t.matches('[data-b-stage]')) { $('[data-b-move]', root).disabled = !t.value; return; }
        if (t.matches('[data-b-owner]')) { $('[data-b-assign]', root).disabled = !t.value; return; }
    });
    var qTimer = null;
    $('[data-q]', root).addEventListener('input', function (e) { clearTimeout(qTimer); var v = e.target.value; qTimer = setTimeout(function () { S.q = v; render(); }, 150); });

    function clearAll() {
        S.q = ''; $('[data-q]', root).value = '';
        S.fl = { owner: '', tag: '', from: '', to: '', min: '', max: '' }; $$('[data-fl]', root).forEach(function (f) { f.value = ''; });
        S.chips = { mine: false, stalled: false, month: false };
        status('Filtros limpios · se muestran todos los negocios del pipeline', 'info');
        render();
    }

    // ── Selección y lote ───────────────────────────────────────────────────
    function toggleSel(id) { if (S.sel[id]) delete S.sel[id]; else S.sel[id] = true; afterSel(); }
    function afterSel() {
        if (SAP.selection) SAP.selection.set(selIds());
        if (S.view === 'kanban') $$('.dv2-kcard', board).forEach(function (c) {
            var id = +c.getAttribute('data-deal'); c.classList.toggle('is-sel', !!S.sel[id]);
            var cb = c.querySelector('[data-sel]'); if (cb) cb.checked = !!S.sel[id];
        });
        var open = fAll().filter(function (d) { return d.status === 'open'; });
        $('[data-sel-all-t]', root).textContent = open.length && open.every(function (d) { return S.sel[d.id]; }) ? 'Quitar selección' : 'Seleccionar visibles';
        renderBulk(); renderActions();
    }
    function selectVisible() {
        var L = S.view === 'lista' ? listBase().filter(function (d) { return d.status === 'open'; }) : fAll().filter(function (d) { return d.status === 'open'; });
        var all = L.length && L.every(function (d) { return S.sel[d.id]; });
        S.sel = {};
        if (!all) L.forEach(function (d) { S.sel[d.id] = true; });
        status(all ? 'Selección quitada' : plural(L.length, 'negocio seleccionado', 'negocios seleccionados'), 'info');
        if (S.view === 'lista' && grid) grid.setChecked(all ? [] : L.map(function (d) { return d.id; }));
        afterSel();
    }
    function clearSel(silent) {
        S.sel = {};
        if (grid && S.view === 'lista') grid.setChecked([]);
        if (!silent) { status('Selección quitada', 'info'); afterSel(); }
    }
    function renderBulk() {
        var ids = selIds();
        var bar = $('[data-bulk]', root);
        bar.hidden = !(ids.length && S.view !== 'pronostico');
        if (bar.hidden) return;
        var L = ids.map(dealById);
        $('[data-bulk-n]', root).textContent = plural(ids.length, 'seleccionado', 'seleccionados');
        $('[data-bulk-sum]', root).textContent = money(sumA(L)) + ' · pond. ' + money(sumW(L));
    }
    function dealsBrief(ids) { return ids.map(dealById).filter(Boolean).map(function (d) { return { id: d.id, folio: d.folio, name: d.name, amount: d.amount }; }); }
    root.addEventListener('click', function (e) {
        var t = e.target;
        if (t.closest('[data-b-move]')) { var sid = +$('[data-b-stage]', root).value; if (sid) bulkMove(selIds(), sid); return; }
        if (t.closest('[data-b-assign]')) { var oid = $('[data-b-owner]', root).value; if (oid) bulkAssign(selIds(), +oid); return; }
        if (t.closest('[data-b-won]')) { openClose('won', selIds()); return; }
        if (t.closest('[data-b-lost]')) { openClose('lost', selIds()); return; }
        if (t.closest('[data-b-del]')) { openDelete(selIds()); return; }
        if (t.closest('[data-b-clear]')) { clearSel(); return; }
    });

    // ── Acciones sobre negocios ────────────────────────────────────────────
    function undoAction(fn) { return { actions: [{ label: 'Deshacer', onClick: fn }] }; }

    function moveTo(ids, sid) {
        var to = stageById(sid);
        if (!to) return;
        if (!cfg.canEdit) { status('Tu rol no puede mover negocios.', 'warn'); return; }
        if (to.is_won || to.is_lost) {
            var openIds = ids.filter(function (id) { var d = dealById(id); return d && d.status === 'open'; });
            if (openIds.length) openClose(to.is_won ? 'won' : 'lost', openIds);
            return;
        }
        var list = ids.map(dealById).filter(function (d) { return d && d.stage_id !== to.id; });
        if (!list.length) return;
        if (list.length > 1) { bulkMove(list.map(function (d) { return d.id; }), to.id); return; }
        var d = list[0];
        fetchJson(tpl(U.move, d.id), { method: 'POST', body: { to_stage_id: to.id } }).then(function (res) {
            var r = res.data || {};
            if (!res.ok) { status(r.message || 'No se pudo mover el negocio.', 'bad'); render(); return; }
            var prev = r.previous_stage_id;
            S.last = { move: [[d.id, prev]] };
            status(r.message, r.tone === 'warn' ? 'warn' : 'ok', undoAction(function () { undoMoves([[d.id, prev]], 'Movimiento deshecho'); }));
            load(true);
        });
    }
    function undoMoves(pairs, msg) {
        Promise.all(pairs.map(function (p) { return fetchJson(tpl(U.move, p[0]), { method: 'POST', body: { to_stage_id: p[1] } }); })).then(function (rs) {
            var bad = rs.filter(function (r) { return !r.ok; })[0];
            status(bad ? ((bad.data && bad.data.message) || 'No se pudo deshacer.') : msg, bad ? 'bad' : 'info');
            load(true);
        });
    }
    function bulkMove(ids, sid) {
        fetchJson(U.bulk, { method: 'POST', body: { ids: ids, action: 'move_stage', stage_id: sid } }).then(function (res) {
            var r = res.data || {};
            if (!res.ok) { status(r.message || 'No se pudieron mover los negocios.', 'bad'); return; }
            var pairs = Object.keys(r.previous || {}).map(function (k) { return [+k, r.previous[k]]; });
            var bs = $('[data-b-stage]', root); if (bs) { bs.value = ''; $('[data-b-move]', root).disabled = true; }
            status(r.message, r.tone === 'warn' ? 'warn' : 'ok', pairs.length ? undoAction(function () { undoMoves(pairs, 'Movimiento deshecho'); }) : {});
            load(true);
        });
    }
    function bulkAssign(ids, ownerId) {
        fetchJson(U.bulk, { method: 'POST', body: { ids: ids, action: 'assign_owner', owner_id: ownerId } }).then(function (res) {
            var r = res.data || {};
            if (!res.ok) { status(r.message || 'No se pudo asignar.', 'bad'); return; }
            var prev = r.previous || {};
            var bo = $('[data-b-owner]', root); if (bo) { bo.value = ''; $('[data-b-assign]', root).disabled = true; }
            status(r.message, 'ok', undoAction(function () {
                var groups = {};
                Object.keys(prev).forEach(function (id) { var k = prev[id] == null ? 'null' : String(prev[id]); (groups[k] = groups[k] || []).push(+id); });
                Promise.all(Object.keys(groups).map(function (k) {
                    return fetchJson(U.bulk, { method: 'POST', body: { ids: groups[k], action: 'assign_owner', owner_id: k === 'null' ? null : +k } });
                })).then(function () { status('Asignación deshecha', 'info'); load(true); });
            }));
            load(true);
        });
    }
    function openClose(kind, ids) {
        if (!ids.length) { status('Selecciona negocios o abre uno', 'warn'); return; }
        if (!DV.openClose) { status('La ventana Ganado/Perdido no está disponible.', 'bad'); return; }
        DV.openClose(kind, ids, { deals: dealsBrief(ids), onDone: function () { load(true); }, onUndo: function () { load(true); } });
    }
    function openDelete(ids) {
        if (!ids.length) return;
        if (!DV.openDelete) { status('Eliminar: la ventana de eliminación aún no está disponible en esta pantalla.', 'warn'); return; }
        DV.openDelete(ids, { deals: dealsBrief(ids), onDone: function () { ids.forEach(function (id) { delete S.sel[id]; }); if (ids.indexOf(S.openId) >= 0) closeDrawer(true); load(true); } });
    }
    function quick(kind, id) {
        var d = dealById(id); if (!d) return;
        if (kind === 'nophone') { status('Llamar a ' + (d.contact || d.customer || d.folio) + ' · sin teléfono registrado', 'warn'); return; }
        if (kind === 'nomail') { status('Correo: ' + (d.contact || d.customer || d.folio) + ' · sin correo registrado', 'warn'); return; }
        if (kind === 'task') { openTask(id); return; }
        if (kind === 'wa') {
            status('Abriendo el Embudo de Venta con el chat de ' + (d.contact || d.customer || d.folio) + '…', 'info');
            fetchJson(tpl(U.whatsapp, id), { method: 'POST', body: {} }).then(function (res) {
                if (res.ok && res.data && res.data.redirect) go(res.data.redirect);
                else status((res.data && res.data.message) || 'No se pudo abrir el chat de WhatsApp.', 'bad');
            });
        }
    }
    function openTask(id) {
        if (!DV.openTaskDialog) { status('Agendar tarea: la captura rápida aún no está disponible en esta pantalla.', 'warn'); return; }
        DV.openTaskDialog(id, { onDone: function () { load(true); } });
    }

    // ── Lista (hoja ALV) ───────────────────────────────────────────────────
    var grid = null;
    var COLS = [
        { key: 'folio', label: 'Folio', type: 'text', frozen: true, link: true, sortable: true, width: 118 },
        { key: 'name', label: 'Negocio · cliente', title: 'Negocio · cliente', type: 'text', sortable: true, width: 300 },
        { key: 'stage', label: 'Etapa', type: 'text', width: 150 },
        { key: 'amount', label: 'Monto', type: 'money', sum: true, sortable: true, width: 120 },
        { key: 'prob', label: 'Prob.', type: 'text', width: 60 },
        { key: 'weighted', label: 'Ponderado', type: 'money', sum: true, sortable: true, width: 118 },
        { key: 'days', label: 'En etapa', type: 'text', sortable: true, width: 118 },
        { key: 'task', label: 'Próxima tarea', type: 'text', width: 220 },
        { key: 'owner', label: 'Responsable', type: 'text', sortable: true, width: 160 },
        { key: 'close', label: 'Cierre', type: 'text', sortable: true, width: 96 },
        { key: 'status', label: 'Estado', type: 'text', width: 92 }
    ];
    var SORT_KEY = {
        folio: function (d) { return d.folio; }, name: function (d) { return norm(d.name); },
        amount: function (d) { return amt(d) == null ? -1 : amt(d); }, weighted: function (d) { return +d.weighted || 0; },
        days: function (d) { return d.status === 'open' ? d.days_in_stage : -1; }, owner: function (d) { return norm(d.owner || ''); },
        close: function (d) { return d.expected_close_date || ''; }
    };
    function listBase() {
        var all = fAll();
        return S.withClosed ? all : all.filter(function (d) { return d.status === 'open'; });
    }
    function gridRow(d) {
        var closed = d.status !== 'open';
        var nt = d.next_task; var du = nt && nt.due_at ? due(nt.due_at) : null;
        var s = stageById(d.stage_id);
        return {
            id: d.id, sku: d.folio, url: tpl(U.show, d.id), _d: d,
            folio: d.folio, name: d.name + (d.customer || d.contact ? ' · ' + [d.customer, d.contact].filter(Boolean).join(' · ') : ''),
            stage: d.stage || '', amount: amt(d), prob: d.probability + ' %', weighted: amt(d) == null ? null : +d.weighted,
            days: closed ? 'Cerrado ' + fd(d.closed_at) : plural(d.days_in_stage, 'día', 'días'),
            task: closed ? (d.lost_reason ? 'Motivo: ' + d.lost_reason : '—') : (nt ? (du ? du.txt + ' · ' : '') + nt.title : 'Sin próxima tarea'),
            owner: d.owner || 'Sin responsable', close: fd(d.expected_close_date), status: d.status_label,
            category_label: s ? s.name + ' · ' + s.probability + ' %' : '—', _order: s ? s.order : 0
        };
    }
    function ensureGrid() {
        if (grid || !SAP.Grid) return;
        grid = new SAP.Grid($('[data-grid]', root), {
            columns: COLS, dataUrl: '', perPage: 'all', canEdit: false, initialActiveKey: 'name',
            onLink: function (row) { openDrawer(row.id); },
            onStatus: function (m, t) { status(String(m || '').replace(/productos/g, 'negocios').replace(/producto/g, 'negocio'), t); },
            onCheck: function (ids) {
                S.sel = {};
                ids.forEach(function (id) { var d = dealById(id); if (d && d.status === 'open') S.sel[id] = true; });
                renderBulk(); renderActions();
            },
            onSelectionInfo: function (txt) { $('[data-sel-info]', root).textContent = String(txt || '').replace(/ · solo lectura$/, ''); },
            emptyHtml: function () { return 'Ningún negocio coincide con los filtros. <button type="button" class="dv2-lnk" data-clear-all-2>Limpiar filtros</button>'; }
        });
        grid.table.setAttribute('aria-label', 'Hoja de Negocios: flechas para moverte, clic en el número de fila selecciona, Enter o clic en el folio abre el resumen');
        grid.sort = { col: 'amount', dir: 'desc' };
        // Datos locales: el tablero ya trae todo el pipeline; la hoja ordena, agrupa y suma aquí.
        grid.load = function () {
            var self = this;
            var base = listBase();
            var sk = SORT_KEY[this.sort.col];
            var dir = this.sort.dir === 'desc' ? -1 : 1;
            var rows = base.map(gridRow);
            rows.sort(function (a, b) {
                if (self.subtotals && a._order !== b._order) return a._order - b._order;
                if (!sk) return 0;
                var x = sk(a._d), y = sk(b._d);
                return (x > y ? 1 : (x < y ? -1 : 0)) * dir;
            });
            this.rows = rows; this.total = rows.length; this.page = 1; this.lastPage = 1;
            this.serverTotals = { count: rows.length };
            this.placeActiveAfterLoad();
            this.render();
            this.reportSelection();
            return Promise.resolve();
        };
        var baseRender = grid.render;
        grid.render = function () { baseRender.apply(this, arguments); decorateGrid(); };
    }
    function decorateGrid() {
        var cols = grid.visibleColumns();
        $$('tr[data-ri]', grid.tbody).forEach(function (tr) {
            var row = grid.rows[+tr.getAttribute('data-ri')]; if (!row) return;
            var d = row._d; var h = health(d); var closed = d.status !== 'open';
            $$('td[data-ci]', tr).forEach(function (td) {
                var c = cols[+td.getAttribute('data-ci')]; if (!c) return;
                td.classList.add('dv2-c-' + c.key);
                if (c.key === 'amount' && row.amount == null) td.classList.add('is-none');
                if (c.key === 'days') td.classList.add(h === 'bad' ? 'is-t-bad' : (h === 'warn' ? 'is-t-warn' : 'is-t-muted'));
                if (c.key === 'task') { var nt = d.next_task; var du = nt && nt.due_at ? due(nt.due_at) : null; td.classList.add(closed ? 'is-t-muted' : (!nt ? 'is-t-warn' : (du && du.tone === 'bad' ? 'is-t-bad' : 'is-t-text'))); }
                if (c.key === 'close' && !closed && d.expected_close_date && d.expected_close_date < TODAY()) td.classList.add('is-t-bad');
                if (c.key === 'status') {
                    var tone = d.status === 'won' ? 'ok' : (d.status === 'lost' ? 'bad' : 'info');
                    td.innerHTML = '<span class="dv2-st dv2-tone-' + tone + '"><span class="dv2-chip__dot"></span>' + esc(d.status_label) + '</span>';
                }
            });
        });
        $$('tr.sap-grid__sum td', grid.tbody).forEach(function (td) {
            td.textContent = td.textContent.replace(/(\d) productos\b/, '$1 negocios').replace(/(\d) producto\b/, '$1 negocio');
        });
    }
    function renderList() {
        ensureGrid();
        if (!grid) return;
        var wasGroup = grid.subtotals;
        grid.subtotals = S.group;
        if (S.group && !wasGroup && !grid.sums.length) grid.sums = ['amount', 'weighted'];
        if (!S.group && wasGroup) grid.sums = [];
        $('[data-alv="sums"]', root).setAttribute('aria-pressed', grid.sums.length ? 'true' : 'false');
        grid.load();
        var base = listBase();
        var openB = base.filter(function (d) { return d.status === 'open'; });
        $('[data-list-count]', root).textContent = plural(base.length, 'negocio', 'negocios') + (S.withClosed ? ' (incluye cerrados)' : ' abiertos');
        $('[data-list-foot-a]', root).textContent = 'Valor: ' + money(sumA(openB)) + ' · ponderado ' + money(sumW(openB));
        $('[data-list-foot-b]', root).textContent = plural(openB.filter(function (d) { return d.stalled; }).length, 'estancado', 'estancados') + ' · ' +
            plural(openB.filter(function (d) { return !d.next_task; }).length, 'sin próxima tarea', 'sin próxima tarea');
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-alv]');
        if (!b || !grid) return;
        var id = b.getAttribute('data-alv');
        if (id === 'detail') { var r = grid.activeRow(); if (r) openDrawer(r.id); else status('Primero elige una fila', 'warn'); }
        else if (id === 'sort-asc' || id === 'sort-desc') {
            var c = grid.activeColumn();
            if (!c || !SORT_KEY[c.key]) { status('Elige una celda de Folio, Negocio, Monto, Ponderado, En etapa, Responsable o Cierre para ordenar', 'warn'); return; }
            grid.sortBy(c.key, id === 'sort-asc' ? 'asc' : 'desc');
        } else if (id === 'sums') {
            grid.sums = grid.sums.length ? [] : ['amount', 'weighted'];
            b.setAttribute('aria-pressed', grid.sums.length ? 'true' : 'false');
            grid.render();
            status(grid.sums.length ? 'Σ Total de Monto y Ponderado' : 'Se quitó el total', 'info');
        } else if (id === 'excel') exportSheet();
        else if (id === 'print') window.print();
    });
    function exportSheet() {
        if (!U.tableExport || !grid) return;
        var cols = grid.visibleColumns();
        var payload = { columns: cols.map(function (c) { return c.label; }), rows: grid.rows.map(function (r) { return cols.map(function (c) { var v = r[c.key]; return c.type === 'money' ? (v == null ? '' : v) : (v == null ? '' : v); }); }) };
        var f = document.createElement('form');
        f.method = 'POST'; f.action = U.tableExport; f.style.display = 'none';
        [['_token', SAP.util ? SAP.util.csrf() : ''], ['title', 'Negocios ' + (data.pipeline ? data.pipeline.name : '')], ['payload', JSON.stringify(payload)]].forEach(function (p) {
            var i = document.createElement('input'); i.type = 'hidden'; i.name = p[0]; i.value = p[1]; f.appendChild(i);
        });
        document.body.appendChild(f); f.submit(); f.remove();
        status('Exportando ' + plural(grid.rows.length, 'fila', 'filas') + ' a Excel…', 'ok', { timeout: 6000 });
    }

    // ── Pronóstico ─────────────────────────────────────────────────────────
    function renderForecast(all) {
        var open = all.filter(function (d) { return d.status === 'open'; });
        var os = openStages();
        var maxS = Math.max.apply(null, os.map(function (s) { return sumA(open.filter(function (d) { return d.stage_id === s.id; })); }).concat([1]));
        $('[data-funnel]', root).innerHTML = os.map(function (s) {
            var L = open.filter(function (d) { return d.stage_id === s.id; }); var v = sumA(L);
            return '<div class="dv2-fun"><span class="dv2-fun__n">' + esc(s.name) + ' <span>· ' + s.probability + ' %</span></span>' +
                '<div class="dv2-fun__bar"><div class="dv2-fun__f" style="width:' + Math.max(2, Math.round(v / maxS * 100)) + '%"></div><span class="dv2-fun__lbl">' + plural(L.length, 'negocio', 'negocios') + '</span></div>' +
                '<span class="dv2-fun__amt">' + money(v) + '</span></div>';
        }).join('');
        $('[data-funnel-note]', root).textContent = 'Los montos sin capturar no suman (' + plural(open.filter(function (d) { return amt(d) == null; }).length, 'negocio', 'negocios') + '). Ganado y Perdido no entran al embudo.';

        var y = +TODAY().slice(0, 4), m = +TODAY().slice(5, 7);
        var MB = [['vencida', 'Fecha vencida']];
        for (var i = 0; i < 4; i++) {
            var mm = (m - 1 + i) % 12, yy = y + Math.floor((m - 1 + i) / 12);
            MB.push([yy + '-' + (mm < 9 ? '0' : '') + (mm + 1), MES[mm].charAt(0).toUpperCase() + MES[mm].slice(1) + ' ' + yy]);
        }
        var bucket = function (d) { return d.expected_close_date < TODAY() ? 'vencida' : d.expected_close_date.slice(0, 7); };
        var rows = MB.map(function (b) { var L = open.filter(function (d) { return d.expected_close_date && bucket(d) === b[0]; }); return { b: b, L: L, r: sumA(L), w: sumW(L) }; });
        var maxM = Math.max.apply(null, rows.map(function (x) { return x.r; }).concat([1]));
        $('[data-months]', root).innerHTML = rows.map(function (x) {
            return '<div class="dv2-mon"><span class="dv2-mon__n' + (x.b[0] === 'vencida' && x.L.length ? ' is-t-bad' : '') + '">' + esc(x.b[1]) + ' <span>(' + x.L.length + ')</span></span>' +
                '<div class="dv2-mon__bar"><div class="dv2-mon__r" style="width:' + Math.round(x.r / maxM * 100) + '%"></div><div class="dv2-mon__w" style="width:' + Math.round(x.w / maxM * 100) + '%"></div></div>' +
                '<span class="dv2-mon__v"><b>' + money(x.w) + '</b> <span>/ ' + money(x.r) + '</span></span></div>';
        }).join('');

        var g = data.goal;
        $('[data-goal]', root).hidden = !g;
        if (g) {
            var wonP = Math.min(100, Math.round(g.won / g.target * 100));
            var expP = Math.max(0, Math.min(100 - wonP, Math.round(g.expected / g.target * 100)));
            $('[data-goal-t]', root).textContent = 'Meta de ' + g.month + (g.owner ? ' · ' + g.owner : '');
            $('[data-goal-v]', root).textContent = money(g.won) + ' de ' + money(g.target) + ' · ' + g.percent + ' %';
            $('[data-goal-won]', root).style.width = wonP + '%';
            var ex = $('[data-goal-exp]', root); ex.style.left = wonP + '%'; ex.style.width = expP + '%';
            $('[data-goal-s]', root).textContent = 'Verde: ganado en ' + g.month + ' · verde claro: ponderado de lo que cierra este mes (' + money(g.expected) + '). ' +
                (g.won + g.expected >= g.target ? 'Con eso se alcanzaría la meta.' : 'Faltarían ' + money(g.target - g.won - g.expected) + ' para la meta.');
        }

        var owners = {};
        all.forEach(function (d) { var k = d.owner_id || 0; (owners[k] = owners[k] || { id: k, n: d.owner || 'Sin responsable', ini: d.owner_initials || '—', L: [] }).L.push(d); });
        $('[data-reps]', root).innerHTML = Object.keys(owners).map(function (k) { return owners[k]; })
            .sort(function (a, b) { return a.n.localeCompare(b.n, 'es'); }).map(function (o) {
                var op = o.L.filter(function (d) { return d.status === 'open'; });
                var w = o.L.filter(function (d) { return d.status === 'won'; });
                var l = o.L.filter(function (d) { return d.status === 'lost'; });
                var st = op.filter(function (d) { return d.stalled; }).length;
                var av = avColors(o.id);
                return '<tr><td class="dv2-reps__first"><span class="dv2-reps__who"><span class="dv2-av" style="background:' + av[0] + ';color:' + av[1] + '" aria-hidden="true">' + esc(o.ini) + '</span>' + esc(o.n) + '</span></td>' +
                    '<td class="is-r">' + op.length + '</td><td class="is-r">' + money(sumA(op)) + '</td><td class="is-r is-b" style="color:#17191c">' + money(sumW(op)) + '</td>' +
                    '<td class="is-r is-b' + (st ? ' is-t-bad' : '') + '">' + st + '</td><td class="is-r">' + w.length + ' · ' + money(sumA(w)) + '</td><td class="is-r">' + l.length + '</td>' +
                    '<td class="is-r is-b dv2-reps__last" style="color:#17191c">' + (w.length + l.length ? Math.round(w.length / (w.length + l.length) * 100) + ' %' : '—') + '</td></tr>';
            }).join('');
    }

    // ── Panel lateral ──────────────────────────────────────────────────────
    var drw = $('[data-drawer]');
    var scrim = $('[data-drawer-scrim]');
    function placeDrawer() {
        var bar = $('.sap-actionbar');
        var top = bar ? Math.max(0, bar.getBoundingClientRect().bottom) : 140;
        document.documentElement.style.setProperty('--dv2-top', top + 'px');
    }
    function openDrawer(id) {
        var d = dealById(id); if (!d) return;
        S.openId = d.id; S.dtab = 'detalle'; S.summary = null;
        placeDrawer();
        drw.hidden = false; scrim.hidden = false;
        status(d.folio + ' · ' + d.name + ' · ' + (d.stage || ''), 'info');
        renderDrawer(); renderActions(); syncUrl(); crumb();
        $$('.dv2-kcard', board).forEach(function (c) { c.classList.toggle('is-open', +c.getAttribute('data-deal') === d.id); });
        refreshSummary();
        setTimeout(function () { var x = $('[data-d-close]', drw); if (x) x.focus(); }, 0);
    }
    function closeDrawer(silent) {
        if (!S.openId) return;
        S.openId = null; S.summary = null;
        drw.hidden = true; scrim.hidden = true;
        crumb();
        $$('.dv2-kcard.is-open', board).forEach(function (c) { c.classList.remove('is-open'); });
        if (!silent) { renderActions(); syncUrl(); status('Regresaste a Negocios · ' + { kanban: 'Kanban', lista: 'Lista', pronostico: 'Pronóstico' }[S.view], 'info'); }
    }
    function crumb() {
        var ol = $('.sap-crumbs'); if (!ol) return;
        $$('[data-dv2-crumb]', ol).forEach(function (n) { n.remove(); });
        var cur = ol.querySelector('.sap-crumbs__current');
        var d = S.openId ? dealById(S.openId) : null;
        if (!cur) return;
        if (d) {
            cur.removeAttribute('aria-current'); cur.classList.remove('sap-crumbs__current');
            cur.setAttribute('data-dv2-neg', ''); cur.innerHTML = '<button type="button" class="dv2-lnk" style="padding:0;font-weight:400;color:#4b5563" title="Cerrar el resumen y volver al tablero">Negocios</button>';
            cur.querySelector('button').addEventListener('click', function () { closeDrawer(); });
            ol.insertAdjacentHTML('beforeend', '<li class="sap-crumbs__sep" aria-hidden="true" data-dv2-crumb>›</li><li class="sap-crumbs__current" aria-current="page" data-dv2-crumb>' + esc(d.folio) + '</li>');
        }
        var neg = ol.querySelector('[data-dv2-neg]');
        if (!d && neg) { neg.removeAttribute('data-dv2-neg'); neg.className = 'sap-crumbs__current'; neg.setAttribute('aria-current', 'page'); neg.textContent = 'Negocios'; }
    }
    function refreshSummary() {
        var id = S.openId; if (!id) return;
        fetchJson(tpl(U.summary, id)).then(function (res) {
            if (S.openId !== id) return;
            if (!res.ok) { status('No se pudo cargar el resumen del negocio.', 'bad'); return; }
            S.summary = res.data; renderDrawer();
        });
    }
    function renderDrawer() {
        var d = S.openId ? dealById(S.openId) : null;
        if (!d) return;
        if (S.summary && S.summary.deal && S.summary.deal.id === d.id) d = Object.assign({}, d, S.summary.deal, { stage_id: d.stage_id });
        var closed = d.status !== 'open';
        var h = health(d);
        var a = amt(d);
        var tone = d.status === 'won' ? 'ok' : (d.status === 'lost' ? 'bad' : 'info');
        drw.setAttribute('aria-label', 'Resumen del negocio ' + d.folio);
        $('[data-d-folio]', drw).textContent = d.folio;
        var st = $('[data-d-status]', drw); st.className = 'dv2-chip dv2-tone-' + tone; st.innerHTML = '<span class="dv2-chip__dot"></span>' + esc(d.status_label);
        var fl = $('[data-d-flag]', drw);
        fl.hidden = !(h === 'bad' || h === 'warn');
        fl.className = 'dv2-flagchip dv2-tone-' + (h === 'bad' ? 'bad' : 'warn');
        fl.textContent = (h === 'bad' ? 'Estancado · ' : 'Atención · ') + d.days_in_stage + ' días';
        $('[data-d-name]', drw).textContent = d.name;
        $('[data-d-co]', drw).textContent = [d.customer, d.contact].filter(Boolean).join(' · ') || '—';
        var past = !closed && d.expected_close_date && d.expected_close_date < TODAY();
        var K = [
            ['Monto', money(a), a == null ? 'is-t-warn' : ''], ['Probabilidad', d.probability + ' %', ''],
            ['Ponderado', a == null ? '—' : money(d.weighted), 'dv2-acc'],
            [closed ? 'Cerrado' : 'Cierre est.', closed ? fd(d.closed_at) : fd(d.expected_close_date), past ? 'is-t-bad' : '']
        ];
        $('[data-d-kpis]', drw).innerHTML = K.map(function (k) { return '<div class="dv2-dk"><span class="dv2-dk__l">' + k[0] + '</span><span class="dv2-dk__v ' + k[2] + '"' + (k[2] === 'dv2-acc' ? ' style="color:#c2410c"' : '') + '>' + esc(k[1]) + '</span></div>'; }).join('');
        var os = openStages(); var oi = -1;
        os.forEach(function (s, i) { if (s.id === d.stage_id) oi = i; });
        $('[data-d-steps-wrap]', drw).hidden = closed;
        $('[data-d-steps]', drw).innerHTML = closed ? '' : os.map(function (s, i) {
            var cls = i < oi ? ' is-done' : (i === oi ? ' is-cur' : '');
            return '<li><button type="button" class="dv2-step' + cls + '" data-step="' + s.id + '"' + (i === oi ? ' aria-current="step"' : '') + (!cfg.canEdit ? ' disabled' : '') + ' title="' + esc(i === oi ? 'Etapa actual' : 'Mover a «' + s.name + '»') + '"><span class="dv2-step__dot"></span><span class="dv2-step__n">' + esc(s.name) + '</span></button></li>';
        }).join('');

        var sm = S.summary && S.summary.deal && S.summary.deal.id === d.id ? S.summary : null;
        var nQ = sm ? sm.quotes.length : d.quotes_count;
        var nT = sm ? sm.tasks.filter(function (t) { return !t.done; }).length : (d.next_task ? 1 : 0);
        $$('[data-d-tab]', drw).forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-d-tab') === S.dtab ? 'true' : 'false'); });
        var cq = $('[data-d-cnt="cot"]', drw); cq.hidden = !nQ; cq.textContent = nQ;
        var ct = $('[data-d-cnt="tar"]', drw); ct.hidden = !nT; ct.textContent = nT;

        var p = $('[data-d-panel]', drw), html = '';
        if (S.dtab === 'detalle') {
            if (!closed && cfg.canEdit) {
                html += '<label class="dv2-drw__mv">Mover a etapa<select data-sap-f4-select data-d-move>' + stages().map(function (s) { return '<option value="' + s.id + '"' + (s.id === d.stage_id ? ' selected' : '') + '>' + esc(s.name + ' · ' + s.probability + ' %') + '</option>'; }).join('') + '</select></label>';
            }
            var F = [
                ['Pipeline / etapa', (d.pipeline || '') + ' › ' + (d.stage || '')], ['Responsable', d.owner || 'Sin responsable'],
                ['Cliente', d.customer || '—'], ['Contacto', d.contact || '—'], ['Correo', d.contact_email || '—'], ['Teléfono', d.contact_phone || '—'],
                ['Monto', a == null ? 'Sin monto' : money2(a, d.currency), a == null ? 'is-t-warn is-b' : 'is-b'], ['Origen', d.source || '—'],
                ['Días en la etapa', closed ? '—' : plural(d.days_in_stage, 'día', 'días'), h === 'bad' ? 'is-t-bad is-b' : (h === 'warn' ? 'is-t-warn is-b' : '')],
                ['Creado', fdl(d.created_at)],
                ['Etiquetas', d.tags && d.tags.length ? d.tags.map(function (t) { return t.name; }).join(', ') : 'Sin etiquetas', '', true]
            ];
            if (d.lost_reason && d.status === 'lost') F.push(['Motivo de pérdida', d.lost_reason, 'is-t-bad is-b', true]);
            F.push(['Notas', d.notes || 'Sin notas', '', true]);
            html += '<dl class="dv2-dl">' + F.map(function (x) { return '<div' + (x[3] ? ' class="is-span"' : '') + '><dt>' + x[0] + '</dt><dd class="' + (x[2] || '') + '">' + esc(x[1]) + '</dd></div>'; }).join('') + '</dl>';
        } else if (S.dtab === 'cot') {
            if (!sm) html = '<div class="dv2-none">Cargando…</div>';
            else {
                var QT = { accepted: 'ok', sent: 'info', draft: 'neu', rejected: 'bad', expired: 'warn' };
                html += sm.quotes.map(function (q) {
                    return '<div class="dv2-qrow">' + svg(IC.doc, 18) + '<div class="dv2-qrow__t"><b>' + esc(q.folio) + '</b><span>Emitida el ' + esc(fdl(q.created_at)) + '</span></div>' +
                        '<span class="dv2-chip dv2-tone-' + (QT[q.status] || 'neu') + '">' + esc(q.status_label) + '</span><b class="dv2-qrow__tot">' + money(q.total) + '</b>' +
                        (q.url ? '<a class="dv2-qrow__a" href="' + esc(q.url) + '">Ver →</a>' : '') + '</div>';
                }).join('');
                if (!sm.quotes.length) html += '<div class="dv2-none">Este negocio no tiene cotizaciones ligadas.</div>';
                if (cfg.canQuote) html += '<a class="dv2-sbtn dv2-addbtn" href="' + esc(tpl(U.quote, d.id)) + '">' + svg(IC.plus) + 'Crear cotización</a>';
            }
        } else if (S.dtab === 'tar') {
            if (!sm) html = '<div class="dv2-none">Cargando…</div>';
            else {
                html += sm.tasks.map(function (t) {
                    var du = t.due_at ? due(t.due_at) : null;
                    var dueTxt = t.done ? 'Completada' : (!du ? 'Sin fecha' : (du.tone === 'bad' ? du.txt : 'Vence ' + (du.txt === 'Hoy' || du.txt === 'Mañana' ? du.txt.toLowerCase() : 'el ' + du.txt)));
                    var dueCls = t.done ? '' : (du && du.tone === 'bad' ? 'is-t-bad is-b' : (du && du.tone === 'warn' ? 'is-t-warn is-b' : ''));
                    return '<label class="dv2-trow' + (t.done ? ' is-done' : '') + '"><input type="checkbox" data-task-toggle="' + t.id + '"' + (t.done ? ' checked' : '') + (U.taskToggle ? '' : ' disabled') + '>' +
                        '<span class="dv2-trow__t"><span class="dv2-trow__n">' + esc(t.title) + '</span><span class="dv2-trow__d ' + dueCls + '">' + esc(dueTxt) + '</span></span></label>';
                }).join('');
                if (!sm.tasks.length) html += '<div class="dv2-none dv2-none--warn">Sin tareas: programa la siguiente para que el negocio no se enfríe.</div>';
                if (cfg.canEdit) html += '<button type="button" class="dv2-sbtn dv2-addbtn" data-d-addtask>' + svg(IC.plus) + 'Agregar tarea</button>';
            }
        } else {
            if (!sm) html = '<div class="dv2-none">Cargando…</div>';
            else html = '<ol class="dv2-hist">' + sm.activity.map(function (x) {
                var at = x.at ? (x.at.slice(0, 10) === TODAY() ? 'Hoy, ' + hhmm(x.at) : fdl(x.at)) : '';
                return '<li><span class="dv2-hist__rail" aria-hidden="true"><span class="dv2-hist__dot is-' + esc(x.tone) + '"></span><span class="dv2-hist__line"></span></span>' +
                    '<span class="dv2-hist__t"><b>' + esc(x.text) + '</b><span>' + esc(at + ' · ' + x.by) + '</span></span></li>';
            }).join('') + '</ol>';
        }
        p.innerHTML = html;

        var fi = $('[data-d-ficha]', drw); fi.href = tpl(U.show, d.id);
        var qb = $('[data-d-quote]', drw); qb.href = tpl(U.quote, d.id); qb.hidden = !cfg.canQuote;
        $('[data-d-task]', drw).hidden = !cfg.canEdit;
        $('[data-d-del]', drw).hidden = !cfg.canDelete;
        $('[data-d-win]', drw).disabled = closed || !cfg.canEdit;
        $('[data-d-lose]', drw).disabled = closed || !cfg.canEdit;
        $('[data-d-closed]', drw).hidden = !closed;
    }
    drw.addEventListener('click', function (e) {
        var t, d = dealById(S.openId); if (!d) return;
        if (e.target.closest('[data-d-close]')) { closeDrawer(); return; }
        if ((t = e.target.closest('[data-d-tab]'))) { S.dtab = t.getAttribute('data-d-tab'); renderDrawer(); return; }
        if ((t = e.target.closest('[data-step]'))) { if (+t.getAttribute('data-step') !== d.stage_id) moveTo([d.id], +t.getAttribute('data-step')); return; }
        if (e.target.closest('[data-d-task]') || e.target.closest('[data-d-addtask]')) { openTask(d.id); return; }
        if (e.target.closest('[data-d-del]')) { openDelete([d.id]); return; }
        if (e.target.closest('[data-d-win]')) { openClose('won', [d.id]); return; }
        if (e.target.closest('[data-d-lose]')) { openClose('lost', [d.id]); return; }
    });
    drw.addEventListener('change', function (e) {
        var t = e.target, d = dealById(S.openId); if (!d) return;
        if (t.matches('[data-d-move]')) { var sid = +t.value; t.value = d.stage_id; moveTo([d.id], sid); return; }
        if (t.matches('[data-task-toggle]')) {
            var tid = +t.getAttribute('data-task-toggle');
            fetchJson(tpl(U.taskToggle, tid), { method: 'POST', body: { done: t.checked } }).then(function (res) {
                var task = S.summary && S.summary.tasks.filter(function (x) { return x.id === tid; })[0];
                if (!res.ok) { status((res.data && res.data.message) || 'No se pudo cambiar la tarea.', 'bad'); renderDrawer(); return; }
                status((t.checked ? 'Tarea completada: ' : 'Tarea reabierta: ') + (task ? task.title : ''), 'ok');
                load(true);
            });
        }
    });
    scrim.addEventListener('click', function () { closeDrawer(); });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || !S.openId || e.defaultPrevented) return;
        if (document.querySelector('.sap-backdrop') || (DV.closeDialogOpen && DV.closeDialogOpen())) return;
        closeDrawer();
    });
    window.addEventListener('resize', function () { sizeBoard(); if (S.openId) placeDrawer(); });

    function sizeBoard() {
        var el = S.view === 'kanban' ? $('[data-board]', root) : (S.view === 'lista' ? $('[data-list]', root) : $('[data-fc]', root));
        if (!el || el.hidden) return;
        var top = el.getBoundingClientRect().top + window.scrollY;
        el.style.height = Math.max(420, window.innerHeight - top - 40 - 28) + 'px';
    }

    // ── Barra de acciones SAP ──────────────────────────────────────────────
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var t = target();
        switch (id) {
            case 'quote': if (t.length === 1) go(tpl(U.quote, t[0])); break;
            case 'won': openClose('won', t); break;
            case 'lost': openClose('lost', t); break;
            case 'tags': if (U.tags) go(U.tags); else status('Etiquetas: no hay pantalla de etiquetas disponible.', 'warn'); break;
            case 'export':
                if (DV.openExport) DV.openExport({ scope: selIds().length ? 'seleccionados' : (anyFilter() ? 'filtrados' : 'todos'), ids: selIds(), filters: exportFilters() });
                else status('Exportar: el panel de exportación aún no está disponible en esta pantalla.', 'warn');
                break;
            case 'refresh':
                load(true).then(function (ok) { if (ok) status('Tablero actualizado a las ' + data.generated_at + ' · ' + plural(data.deals.length, 'negocio', 'negocios') + ' en «' + (data.pipeline ? data.pipeline.name : '') + '»', 'ok'); });
                break;
            case 'print': window.print(); break;
            case 'view-kanban': case 'view-lista': case 'view-pronostico':
                var v = id.slice(5);
                if (v !== S.view) { S.view = v; clearSel(true); if (SAP.selection) SAP.selection.set([]); render(); status('Vista: ' + { kanban: 'Kanban', lista: 'Lista', pronostico: 'Pronóstico' }[v], 'info'); }
                break;
        }
    });
    function exportFilters() {
        // Claves acordadas con deals-export.js (DEL).
        return { pipeline_id: S.pipelineId, q: S.q, owner_id: S.fl.owner, tag_id: S.fl.tag, close_from: S.fl.from, close_to: S.fl.to, min: S.fl.min, max: S.fl.max,
            mine: S.chips.mine ? 1 : 0, stalled: S.chips.stalled ? 1 : 0, closing_this_month: S.chips.month ? 1 : 0,
            include_closed: S.view === 'lista' && S.withClosed ? 1 : 0 };
    }

    // ── Inicio ─────────────────────────────────────────────────────────────
    load().then(function (ok) {
        if (ok && cfg.openDeal && dealById(cfg.openDeal)) openDrawer(cfg.openDeal);
    });
})();
