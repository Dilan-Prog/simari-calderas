/*
 * Cotizaciones v2 · técnicos del servicio (Cotizacion-crear.dc.html, techView / techChips). Con la pestaña de cabecera
 * «Servicio técnico» activa, la lista de técnicos (partials/techs) ocupa el lugar de las partidas ([data-qv2-items]);
 * «Ver partidas» / «Ver técnicos» alternan. Marcar la casilla asigna (varios); el campo «Técnicos» de la cabecera
 * (#qdTechChips) muestra los asignados como chips de solo lectura.
 *
 * Filas: ayuda F4 «technicians» (?date= fecha del servicio, ?quote_id=) → {id, code, name, position, zone, week,
 * status, available}. Un técnico no disponible (Ocupado / Vacaciones / Inactivo) no se puede marcar, pero si ya
 * estaba asignado sí se puede quitar.
 *
 * API: window.QuoteTechs = { ids(), onChange(fn), onTab(key), setReadonly(bool), reload() }. quotes-doc.js lee ids()
 * al armar el payload (service_technician_ids[]) y avisa el cambio de pestaña. ES5, sin build.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    var DOC = window.QV2_DOC;
    if (!DOC || window.QuoteTechs) return;

    var U = DOC.urls || {};
    var Q = DOC.quote || {};
    var TONES = { ok: ['#15803d', '#e6f4ea'], warn: ['#a16207', '#fef3c7'], bad: ['#b91c1c', '#fde8e8'], neu: ['#4b5563', '#f0f1f3'] };
    var ST_TONE = { 'Disponible': 'ok', 'Ocupado': 'warn', 'Vacaciones': 'neu', 'Inactivo': 'neu' };

    var sel = [];          // ids asignados (enteros), en orden de asignación
    var known = {};        // id → {id, name, code}
    var rows = null;       // filas de la ayuda F4 para la fecha cargada
    var loadedKey = null, loading = false, reqSeq = 0;
    var tabOn = false, hideList = false, readonly = false;
    var listeners = [];

    function $(s, c) { return (c || document).querySelector(s); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone) { if (SAP.status) SAP.status(msg, tone); }
    function code(id) { var s = String(id); while (s.length < 4) s = '0' + s; return 'U-' + s; }
    // Fechas visibles DD/MM/AAAA.
    function dtxt(iso) { if (window.SAP && SAP.date && SAP.date.format) return SAP.date.format(iso, { time: false }); var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso || '')); return m ? m[3] + '/' + m[2] + '/' + m[1] : (iso || ''); }
    function has(id) { return sel.indexOf(Number(id)) > -1; }

    // ---------- estado inicial (servidor) ----------
    (Q.service_technicians || []).forEach(function (t) { if (t && t.id) known[t.id] = { id: Number(t.id), name: t.name || ('Usuario #' + t.id), code: t.code || code(t.id) }; });
    (Q.service_technician_ids || []).forEach(function (id) {
        id = Number(id);
        if (id && sel.indexOf(id) < 0) { sel.push(id); if (!known[id]) known[id] = { id: id, name: 'Usuario #' + id, code: code(id) }; }
    });
    if (!sel.length && Q.technician && Q.technician.id) {
        var t0 = Q.technician;
        sel.push(Number(t0.id));
        known[t0.id] = { id: Number(t0.id), name: t0.name || ('Usuario #' + t0.id), code: code(t0.id) };
    }

    // ---------- datos ----------
    function serviceDate() {
        var h = document.querySelector('[data-sap-dp][data-name="service_date"] [data-dp-value]');
        return h && /^\d{4}-\d{2}-\d{2}$/.test(h.value) ? h.value : '';
    }
    function url() {
        if (!U.f4) return '';
        var base = U.f4.replace('__ENTITY__', 'technicians');
        var qs = [];
        var d = serviceDate();
        if (d) qs.push('date=' + encodeURIComponent(d));
        if (Q.id) qs.push('quote_id=' + encodeURIComponent(Q.id));
        return base + (qs.length ? (base.indexOf('?') > -1 ? '&' : '?') + qs.join('&') : '');
    }
    function load(force) {
        var key = serviceDate() + '|' + (Q.id || '');
        if (!force && (loading || key === loadedKey)) return;
        var u = url();
        if (!u || !SAP.fetchJson) { rows = []; loadedKey = key; render(); return; }
        loading = true;
        var my = ++reqSeq;
        render();
        SAP.fetchJson(u).then(function (r) {
            if (my !== reqSeq) return;
            loading = false;
            loadedKey = key;
            rows = r.ok && r.data && r.data.rows ? r.data.rows : [];
            rows.forEach(function (x) { if (x && x.id != null) known[x.id] = { id: Number(x.id), name: x.name || x.label || ('Usuario #' + x.id), code: x.code || code(x.id) }; });
            if (!r.ok) status('No se pudo cargar la lista de técnicos.', 'bad');
            render();
            paintChips();
        }, function () {
            if (my !== reqSeq) return;
            loading = false; rows = []; render();
            status('No se pudo cargar la lista de técnicos: sin conexión.', 'bad');
        });
    }
    function isAvailable(r) {
        if (r.available === false || r.available === 0) return false;
        if (r.available === true || r.available === 1) return true;
        return !r.status || r.status === 'Disponible';
    }
    /** Filas para pintar: las de la ayuda F4 más los asignados que no vinieron (p. ej. usuarios dados de baja). */
    function viewRows() {
        var list = (rows || []).slice();
        var seen = {};
        list.forEach(function (r) { seen[r.id] = 1; });
        sel.forEach(function (id) {
            if (seen[id]) return;
            var k = known[id] || { id: id, name: 'Usuario #' + id, code: code(id) };
            list.push({ id: id, code: k.code, name: k.name, position: '', zone: '', week: '', status: 'Inactivo', available: false, note: 'ya no aparece en la lista de técnicos activos' });
        });
        return list;
    }

    // ---------- pintar ----------
    function paintChips() {
        var box = $('#qdTechChips');
        if (!box) return;
        box.innerHTML = sel.length
            ? sel.map(function (id) { var k = known[id] || {}; return '<span class="qd-techchip" role="listitem" title="' + esc((k.code || code(id)) + ' · ' + (k.name || '')) + '">' + esc(k.name || ('Usuario #' + id)) + '</span>'; }).join('')
            : '<span class="qd-techchips__none">Sin técnicos · márcalos en la lista de abajo</span>';
        var n = sel.length;
        box.title = (n ? (n === 1 ? '1 técnico: ' : n + ' técnicos: ') + sel.map(function (id) { return (known[id] || {}).name || ('Usuario #' + id); }).join(', ') + ' · ' : '') +
            'Técnicos encargados · se asignan en la lista de técnicos de abajo';
    }
    function render() {
        var sec = $('#qdTechs');
        if (!sec) return;
        var list = viewRows();
        var dispN = (rows || []).filter(isAvailable).length;
        var d = serviceDate();
        sec.querySelector('[data-qt-title]').textContent = 'Técnicos disponibles · ' + sel.length + (sel.length === 1 ? ' asignado' : ' asignados');
        sec.querySelector('[data-qt-sub]').textContent = loading && !rows ? 'Cargando técnicos…'
            : dispN + ' de ' + (rows || []).length + ' disponibles' + (d ? ' el ' + dtxt(d) : ' · sin fecha del servicio: disponibilidad de hoy') + ' · ocupados y de vacaciones no se pueden asignar';
        var body = sec.querySelector('[data-qt-body]');
        if (!rows) { body.innerHTML = '<tr><td colspan="7" class="qd-muted">Cargando técnicos…</td></tr>'; return; }
        if (!list.length) { body.innerHTML = '<tr><td colspan="7" class="qd-muted">No hay usuarios activos con rol de técnico.</td></tr>'; return; }
        body.innerHTML = list.map(function (r) {
            var on = has(r.id), can = isAvailable(r);
            var st = r.status || (can ? 'Disponible' : 'No disponible');
            var tone = TONES[ST_TONE[st] || (can ? 'ok' : 'neu')];
            var why = r.note || r.reason || '';
            var name = r.name || r.label || ('Usuario #' + r.id);
            var tip = can ? (on ? name + ' · asignado · desmarca para quitarlo' : name + ' · marca para asignarlo')
                : name + ' · ' + st + (why ? ': ' + why : '') + (on ? ' · ya asignado: puedes quitarlo' : ' · no se puede asignar');
            var dis = readonly || (!can && !on);
            return '<tr class="' + (on ? 'is-on' : (can ? '' : 'is-off')) + '" title="' + esc(tip) + '" data-id="' + esc(r.id) + '">' +
                '<td class="qt-c"><input type="checkbox" data-qt-ck="' + esc(r.id) + '"' + (on ? ' checked' : '') + (dis ? ' disabled' : '') +
                    ' aria-label="' + esc((on ? 'Quitar a ' : 'Asignar a ') + name) + '" title="' + esc(tip) + '"></td>' +
                '<td class="qt-key">' + esc(r.code || code(r.id)) + '</td>' +
                '<td class="qt-name">' + esc(name) + '</td>' +
                '<td>' + esc(r.position || '—') + '</td>' +
                '<td>' + esc(r.zone || '—') + '</td>' +
                '<td class="qt-r">' + esc(r.week === '' || r.week == null ? '—' : r.week) + '</td>' +
                '<td><span class="qt-st" style="color:' + tone[0] + ';background:' + tone[1] + '">' + esc(st) + '</span></td></tr>';
        }).join('');
    }
    function apply() {
        var items = document.querySelector('[data-qv2-items]');
        var sec = $('#qdTechs');
        var link = $('#qdTechLink');
        var show = tabOn && !hideList;
        if (items) items.hidden = show;
        if (sec) sec.hidden = !show;
        if (link) link.hidden = !(tabOn && hideList);
        if (show) load(false);
    }

    // ---------- acciones ----------
    function toggle(id, cb) {
        id = Number(id);
        var r = viewRows().filter(function (x) { return Number(x.id) === id; })[0] || { id: id };
        var on = has(id), can = isAvailable(r);
        var name = r.name || (known[id] || {}).name || ('Usuario #' + id);
        if (readonly) { if (cb) cb.checked = on; return; }
        if (!on && !can) {
            if (cb) cb.checked = false;
            status(name + ': ' + String(r.status || 'no disponible').toLowerCase() + (r.note || r.reason ? ' · ' + (r.note || r.reason) : '') + ' · no se puede asignar', 'bad');
            return;
        }
        if (on) sel = sel.filter(function (x) { return x !== id; }); else sel.push(id);
        if (!known[id]) known[id] = { id: id, name: name, code: r.code || code(id) };
        render();
        paintChips();
        status((on ? 'Técnico quitado: ' : 'Técnico asignado: ') + name + ' · ' + sel.length + (sel.length === 1 ? ' asignado' : ' asignados'), 'info');
        listeners.forEach(function (fn) { try { fn(sel.slice()); } catch (e) { if (window.console) console.error(e); } });
    }
    function wire() {
        var sec = $('#qdTechs');
        var zone = $('#qdItems') || document;
        zone.addEventListener('click', function (e) {
            var b = e.target.closest('[data-qt-show]');
            if (!b) return;
            hideList = b.getAttribute('data-qt-show') === 'items';
            apply();
            status(hideList ? 'Partidas · «Ver técnicos» regresa a la lista de técnicos' : 'Técnicos disponibles · marca la casilla para asignar', 'info');
            var f = hideList ? $('#qdTechLink [data-qt-show]') : $('#qdTechs [data-qt-show]');
            if (f) try { f.focus(); } catch (x) {}
        });
        if (sec) sec.addEventListener('change', function (e) {
            var ck = e.target.closest('[data-qt-ck]');
            if (ck) toggle(ck.getAttribute('data-qt-ck'), ck);
        });
        document.addEventListener('sap:date-change', function (e) {
            if (!e.detail || e.detail.name !== 'service_date') return;
            loadedKey = null;
            if (tabOn) load(true); else rows = null;
        });
    }

    function init() {
        var root = $('#qdRoot');
        readonly = !!(root && root.getAttribute('data-readonly') === '1');
        wire();
        paintChips();
        render();
        var cur = document.querySelector('[data-qd-tab][aria-selected="true"]');
        if (cur && cur.getAttribute('data-qd-tab') === 'servicio') { tabOn = true; apply(); }
    }

    window.QuoteTechs = {
        ids: function () { return sel.slice(); },
        onChange: function (fn) { if (typeof fn === 'function') listeners.push(fn); },
        onTab: function (key) { tabOn = key === 'servicio'; hideList = false; apply(); },
        setReadonly: function (ro) { readonly = !!ro; render(); },
        reload: function () { loadedKey = null; if (tabOn) load(true); else rows = null; }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
