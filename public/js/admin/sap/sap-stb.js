/*
 * Capa SAP — barra estándar (stb), copiada del diseño aprobado
 * (ProductosVistaGeneral.dc.html / Modulo.dc.html: stbVals, stbFind, stbInstallKeys).
 *
 *   ✓ Continuar (Enter)      → sap:action {id:'enter'}
 *   Guardar (Ctrl+S)         → la acción «save» de la página (o sap:action 'save')
 *   ← Atrás (F3)             → la acción «back» de la página o el enlace de la barra
 *   ↑ Finalizar (Shift+F3)   → vista general del módulo
 *   ✕ Cancelar (F12)         → sale a Inicio; con cambios: «¿Desea guardar…?» (No → sap:action 'discard')
 *   Imprimir (Ctrl+P)        → la acción «print» de la página (o sap:action 'print' y, si nadie la atiende, window.print())
 *   Buscar (Ctrl+F), siguiente (Ctrl+G), anterior (Ctrl+Shift+G) → buscar en la pantalla
 *   |◀ ◀ ▶ ▶| e índice        → posiciones que registra la página con SAP.stb.setPositions(); emite sap:position
 *
 * API: SAP.stb.setPositions({cur, total, unit, items:[{n,t}], title, head, prevTip, nextTip, go(n)} | null)
 *      SAP.stb.message(texto, 'ok'|'info'|'warn'|'bad')
 *      SAP.stb.refresh()   (vuelve a leer si Guardar está disponible)
 * Sin dependencias; requiere sap-shell.js.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.stb && SAP.stb.__ready) return;

    var bar = null;
    var state = { pos: null, findOpen: false, q: '', fN: 0, fI: 0, pidxOpen: false };

    function $(sel, root) { return (root || bar || document).querySelector(sel); }
    function emit(name, detail) {
        var ev = new CustomEvent(name, { detail: detail, cancelable: true });
        document.dispatchEvent(ev);
        return ev;
    }
    function pageBtn(id) { return document.querySelector('.sap-actionbar [data-sap-action="' + id + '"]'); }
    function isDirty() { return !!(SAP.dirty && SAP.dirty.get && SAP.dirty.get()); }
    function title() { return (bar && bar.getAttribute('data-stb-title')) || ((document.querySelector('[data-sap-title]') || {}).textContent || '').trim(); }
    function nrm(s) {
        var o = '';
        s = String(s == null ? '' : s);
        for (var i = 0; i < s.length; i++) {
            var c = s[i].normalize ? s[i].normalize('NFD')[0] : s[i];
            o += c.toLowerCase();
        }
        return o;
    }
    function go(url) { if (!url || url === '#') return; if (SAP.navigate) SAP.navigate(url); else window.location.href = url; }

    /** Pide «¿Desea guardar los cambios?» si hay cambios; luego corre fn. */
    function guard(fn) {
        if (!isDirty() || !SAP.confirmSave) { fn(); return; }
        var custom = SAP.dirty && SAP.dirty.leaveText ? SAP.dirty.leaveText() : null;
        if (custom && SAP.confirmLeave) {
            SAP.confirmLeave(custom).then(function (go) { if (go) { emit('sap:action', { id: 'discard', menuId: null, source: 'stb' }); SAP.dirty.set(false); fn(); } });
            return;
        }
        SAP.confirmSave(title()).then(function (ans) {
            if (ans === 'cancel') return;
            if (ans === 'no') { emit('sap:action', { id: 'discard', menuId: null, source: 'stb' }); SAP.dirty.set(false); fn(); return; }
            SAP.dirty.save().then(function (ok) {
                if (ok) { SAP.dirty.set(false); fn(); }
                else if (SAP.status) SAP.status('No se guardó: corrige los campos marcados antes de salir', 'bad');
            });
        });
    }

    // ---------- mensaje de la derecha ----------
    var msgTimer = null;
    function message(text, kind) {
        var m = $('[data-stb-msg]');
        if (!m) return;
        clearTimeout(msgTimer);
        if (!text) { m.hidden = true; return; }
        m.setAttribute('data-kind', kind || 'ok');
        $('[data-stb-msg-text]').textContent = text;
        m.title = text;
        m.hidden = false;
        msgTimer = setTimeout(function () { m.hidden = true; }, 8000);
    }

    // ---------- Guardar ----------
    function refreshSave() {
        var b = $('[data-stb="save"]');
        if (!b) return;
        var pb = pageBtn('save');
        var on = pb ? !pb.disabled : isDirty();
        b.disabled = !on;
        var tip = $('[data-stb-tip="save"]');
        if (tip) tip.textContent = on ? 'Guardar (Ctrl+S)' : (pb || isDirty() ? 'Guardar (Ctrl+S): no hay cambios' : 'Guardar: esta pantalla no tiene nada que guardar');
    }
    function doSave() {
        var pb = pageBtn('save');
        if (pb) { if (!pb.disabled) SAP.actions.trigger('save'); return; }
        emit('sap:action', { id: 'save', menuId: null, source: 'stb' });
    }

    // ---------- Navegación ----------
    function linkHref(which) {
        var a = $('[data-stb="' + which + '"]');
        var h = a && a.getAttribute('href');
        return h && h !== '#' ? h : '';
    }
    function doBack() {
        var pb = pageBtn('back');
        if (pb && !pb.disabled) { SAP.actions.trigger('back'); return; }
        go(linkHref('back'));
    }
    function doUp() {
        if (emit('sap:action', { id: 'up', menuId: null, source: 'stb' }).defaultPrevented) return;
        go(linkHref('up'));
    }
    function doExit() {
        if (emit('sap:action', { id: 'exit', menuId: null, source: 'stb' }).defaultPrevented) return;
        var href = linkHref('exit');
        guard(function () { if (href) window.location.href = href; });
    }

    // ---------- Imprimir ----------
    function doPrint() {
        var pb = pageBtn('print');
        if (pb) {
            if (pb.disabled) { message(pb.getAttribute('data-sap-tip') || 'Imprimir no está disponible en esta pantalla', 'info'); return; }
            SAP.actions.trigger('print');
            return;
        }
        var ev = emit('sap:action', { id: 'print', menuId: null, source: 'stb' });
        if (!ev.defaultPrevented) window.print();
    }

    // ---------- Buscar en la pantalla ----------
    var hasHL = typeof CSS !== 'undefined' && CSS.highlights && typeof Highlight !== 'undefined';
    function findScope() { return document.querySelector('[data-sap-page]') || document.body; }
    function clearHits(scope) {
        Array.prototype.forEach.call(scope.querySelectorAll('[data-stb-hit]'), function (el) { el.removeAttribute('data-stb-hit'); });
        if (hasHL) { CSS.highlights.delete('stb-hit'); CSS.highlights.delete('stb-cur'); }
    }
    function runFind(q, i) {
        var scope = findScope();
        clearHits(scope);
        var nq = nrm(q).trim();
        if (!nq) return { n: 0, i: 0 };
        var hits = [];
        var visible = function (el) { return el && el.getClientRects && el.getClientRects().length > 0; };
        var walker = document.createTreeWalker(scope, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT, {
            acceptNode: function (n) {
                if (n.nodeType === 1) {
                    if (n === bar || n.classList.contains('sap-sr-only') || n.classList.contains('sap-tooltip') || /^(SCRIPT|STYLE|TEMPLATE|DATALIST|OPTION|SVG)$/i.test(n.tagName)) return NodeFilter.FILTER_REJECT;
                    if (/^(INPUT|TEXTAREA|SELECT)$/.test(n.tagName) && visible(n)) {
                        var val = n.tagName === 'SELECT' ? (n.options && n.selectedIndex >= 0 ? n.options[n.selectedIndex].text : '') : n.value;
                        if (n.type !== 'checkbox' && n.type !== 'radio' && n.type !== 'hidden' && nrm(val).indexOf(nq) >= 0) hits.push({ el: n });
                        return NodeFilter.FILTER_REJECT;
                    }
                    return NodeFilter.FILTER_SKIP;
                }
                return NodeFilter.FILTER_ACCEPT;
            }
        });
        var node;
        while ((node = walker.nextNode()) && hits.length < 500) {
            if (node.nodeType !== 3 || !visible(node.parentElement)) continue;
            var txt = node.nodeValue, m = '';
            for (var j = 0; j < txt.length; j++) { var c = nrm(txt[j]); m += c.length === 1 ? c : '?'; }
            var from = 0, pos;
            while ((pos = m.indexOf(nq, from)) >= 0 && hits.length < 500) {
                var r = document.createRange();
                r.setStart(node, pos); r.setEnd(node, pos + nq.length);
                hits.push({ r: r, el: node.parentElement });
                from = pos + nq.length;
            }
        }
        var n = hits.length;
        if (!n) return { n: 0, i: 0 };
        var idx = ((i % n) + n) % n;
        if (hasHL) {
            var others = hits.filter(function (h, k) { return h.r && k !== idx; }).map(function (h) { return h.r; });
            CSS.highlights.set('stb-hit', new Highlight(...others));
            if (hits[idx].r) CSS.highlights.set('stb-cur', new Highlight(hits[idx].r));
        }
        hits.forEach(function (h, k) { if (!h.r || !hasHL) h.el.setAttribute('data-stb-hit', k === idx ? 'cur' : '1'); });
        try { hits[idx].el.scrollIntoView({ block: 'center', inline: 'nearest' }); } catch (e) { /* nada */ }
        return { n: n, i: idx };
    }
    function renderFind() {
        var cnt = $('[data-stb-count]');
        if (cnt) cnt.textContent = !state.q ? '' : (state.fN ? (state.fI + 1) + ' de ' + state.fN : 'Sin coincidencias');
        var dis = !state.q || !state.fN;
        $('[data-stb-fprev]').disabled = dis;
        $('[data-stb-fnext]').disabled = dis;
    }
    function findAt(i) {
        var r = runFind(state.q, i);
        state.fN = r.n; state.fI = r.i;
        renderFind();
    }
    function openFind() {
        closePidx();
        var box = $('[data-stb-find]');
        box.hidden = false;
        state.findOpen = true;
        $('[data-stb="find"]').setAttribute('aria-expanded', 'true');
        var inp = $('[data-stb-q]');
        setTimeout(function () { inp.focus(); inp.select(); }, 0);
        if (state.q) findAt(state.fI);
    }
    function closeFind() {
        var box = $('[data-stb-find]');
        if (!box || box.hidden) return false;
        box.hidden = true;
        state.findOpen = false;
        $('[data-stb="find"]').setAttribute('aria-expanded', 'false');
        clearHits(findScope());
        return true;
    }
    function findStep(d) {
        if (!state.findOpen) openFind();
        if (state.q) findAt(state.fI + d);
    }

    // ---------- Posiciones ----------
    function renderPos() {
        var P = state.pos;
        var has = !!(P && P.total > 0);
        var cur = has ? Math.max(1, Math.min(P.total, P.cur || 1)) : 0;
        var unit = (P && P.unit) || 'página';
        $('[data-stb="pfirst"]').disabled = !has || cur <= 1;
        $('[data-stb="pprev"]').disabled = !has || cur <= 1;
        $('[data-stb="pnext"]').disabled = !has || cur >= P.total;
        $('[data-stb="plast"]').disabled = !has || cur >= P.total;
        var tips = {
            pfirst: 'Primera ' + unit + ' (Ctrl+RePág)',
            pprev: ((P && P.prevTip) || (unit === 'página' ? 'Página anterior' : 'Anterior')) + ' (RePág)',
            pnext: ((P && P.nextTip) || (unit === 'página' ? 'Página siguiente' : 'Siguiente')) + ' (AvPág)',
            plast: 'Última ' + unit + ' (Ctrl+AvPág)'
        };
        Object.keys(tips).forEach(function (k) { var t = $('[data-stb-tip="' + k + '"]'); if (t) t.textContent = tips[k]; });
        var lab = $('[data-stb-plabel]');
        lab.hidden = !has;
        lab.textContent = has ? cur + ' / ' + P.total : '';
        lab.title = has ? (P.title || (unit.charAt(0).toUpperCase() + unit.slice(1) + ' ' + cur + ' de ' + P.total)) : '';
        var items = has ? (P.items || []) : [];
        $('[data-stb="pidx"]').disabled = !items.length;
        $('[data-stb-pidx-head]').textContent = 'ÍNDICE DE POSICIONES' + (has ? ' · ' + (P.head || String(P.total)) : '');
        var list = $('[data-stb-pidx-list]');
        list.innerHTML = '';
        items.forEach(function (it, k) {
            var n = it.n || k + 1;
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'stb-mi'; b.setAttribute('role', 'option');
            b.setAttribute('aria-selected', n === cur ? 'true' : 'false');
            b.innerHTML = '<span class="stb-mi__n"></span><span class="stb-mi__t"></span><span class="stb-mi__ck"></span>';
            b.children[0].textContent = String(n);
            b.children[1].textContent = it.t || '';
            b.children[2].textContent = n === cur ? '✓' : '';
            b.addEventListener('click', function () { closePidx(); posGo(n); });
            list.appendChild(b);
        });
        if (!items.length) closePidx();
    }
    function posGo(n) {
        var P = state.pos;
        if (!P || !(P.total > 0)) return;
        n = Math.max(1, Math.min(P.total, n));
        if (n === (P.cur || 1)) return;
        guard(function () {
            var ev = emit('sap:position', { n: n, total: P.total, unit: P.unit || 'página' });
            if (ev.defaultPrevented) return;
            if (typeof P.go === 'function') P.go(n);
        });
    }
    function togglePidx() {
        var pop = $('[data-stb-pidx]');
        if (pop.hidden) { closeFind(); pop.hidden = false; $('[data-stb="pidx"]').setAttribute('aria-expanded', 'true'); state.pidxOpen = true; var f = pop.querySelector('[aria-selected="true"]') || pop.querySelector('button'); if (f) f.focus(); }
        else closePidx();
    }
    function closePidx() {
        var pop = $('[data-stb-pidx]');
        if (!pop || pop.hidden) return false;
        pop.hidden = true; state.pidxOpen = false;
        $('[data-stb="pidx"]').setAttribute('aria-expanded', 'false');
        return true;
    }

    // ---------- clics ----------
    function onClick(e) {
        var t = e.target.closest('[data-stb]');
        if (!t || !bar.contains(t)) return;
        e.preventDefault();
        if (t.disabled || t.getAttribute('aria-disabled') === 'true') return;
        switch (t.getAttribute('data-stb')) {
            case 'ok': emit('sap:action', { id: 'enter', menuId: null, source: 'stb' }); break;
            case 'save': doSave(); break;
            case 'back': doBack(); break;
            case 'up': doUp(); break;
            case 'exit': doExit(); break;
            case 'print': doPrint(); break;
            case 'find': if (state.findOpen) closeFind(); else openFind(); break;
            case 'next': findStep(1); break;
            case 'prev': findStep(-1); break;
            case 'pfirst': posGo(1); break;
            case 'pprev': posGo(((state.pos && state.pos.cur) || 1) - 1); break;
            case 'pnext': posGo(((state.pos && state.pos.cur) || 1) + 1); break;
            case 'plast': posGo(state.pos ? state.pos.total : 1); break;
            case 'pidx': togglePidx(); break;
        }
    }

    // ---------- teclado (como stbInstallKeys del diseño: fase de captura) ----------
    function editing(t) { return !!(t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName || ''))); }
    function onKey(e) {
        if (!bar || !document.contains(bar)) return;
        var k = e.key, ctrl = e.ctrlKey || e.metaKey, sh = e.shiftKey, act = null;
        var dialogOpen = !!document.querySelector('.sap-backdrop');
        if (k === 'Escape') {
            if (dialogOpen) return;
            if (closeFind() || closePidx()) { e.preventDefault(); e.stopPropagation(); }
            return;
        }
        if (dialogOpen) return;
        if (k === 'F3' && !ctrl) act = sh ? 'up' : 'back';
        else if (k === 'F12') act = 'exit';
        else if (ctrl && !sh && !e.altKey && (k === 'p' || k === 'P')) act = 'print';
        else if (ctrl && !sh && !e.altKey && (k === 'f' || k === 'F')) act = 'find';
        else if (ctrl && !e.altKey && (k === 'g' || k === 'G')) act = sh ? 'prev' : 'next';
        else if ((k === 'PageUp' || k === 'PageDown') && !editing(e.target) && state.pos && state.pos.total > 0
                 && !(e.target.closest && e.target.closest('[role="grid"], .sap-grid'))) {
            act = k === 'PageUp' ? (ctrl ? 'pfirst' : 'pprev') : (ctrl ? 'plast' : 'pnext');
        }
        if (!act) return;
        var el = bar.querySelector('[data-stb="' + act + '"]');
        if (!el) return;
        e.preventDefault(); e.stopPropagation();
        if (act === 'find') { openFind(); return; }
        if (el.disabled || el.getAttribute('aria-disabled') === 'true') return;
        el.click();
    }
    // Ctrl+S sin acción «save» en la página: lo atiende la barra estándar (y nunca abre «Guardar página» del navegador).
    function onKeyLate(e) {
        if (e.defaultPrevented || !bar) return;
        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && (e.key === 's' || e.key === 'S')) {
            if (document.querySelector('.sap-backdrop')) return;
            e.preventDefault();
            var b = bar.querySelector('[data-stb="save"]');
            if (b && !b.disabled) doSave();
        }
    }

    function init() {
        bar = document.querySelector('[data-stb-bar]');
        if (!bar) return;
        bar.addEventListener('click', onClick);
        var q = $('[data-stb-q]');
        q.addEventListener('input', function () { state.q = q.value; state.fI = 0; findAt(0); });
        q.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); if (state.q) findAt(state.fI + (e.shiftKey ? -1 : 1)); }
        });
        $('[data-stb-fprev]').addEventListener('click', function () { findStep(-1); });
        $('[data-stb-fnext]').addEventListener('click', function () { findStep(1); });
        $('[data-stb-fclose]').addEventListener('click', function () { closeFind(); });
        document.addEventListener('mousedown', function (e) {
            if (state.pidxOpen && !e.target.closest('.stb-rel')) closePidx();
        });
        // Guardar sigue a la acción «save» de la página o a SAP.dirty.
        document.addEventListener('sap:dirty', refreshSave);
        document.addEventListener('sap:selection', refreshSave);
        var pb = pageBtn('save');
        if (pb && window.MutationObserver) new MutationObserver(refreshSave).observe(pb, { attributes: true, attributeFilter: ['disabled'] });
        refreshSave();
        renderPos();
    }

    window.addEventListener('keydown', onKey, true);
    document.addEventListener('keydown', onKeyLate);

    SAP.stb = {
        __ready: true,
        setPositions: function (p) { state.pos = p && p.total > 0 ? p : null; if (bar) renderPos(); },
        message: message,
        refresh: refreshSave,
        openFind: function () { if (bar) openFind(); },
        closeFind: function () { if (bar) closeFind(); }
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
