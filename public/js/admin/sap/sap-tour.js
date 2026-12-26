/* Recorrido guiado de las pantallas SAP. Datos en #sapTourData (componente <x-sap.tour>); solo explica: no guarda ni cambia nada. */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    var btn = document.querySelector('[data-sap-tour]');
    var data = document.getElementById('sapTourData');
    if (!data || SAP.tour) return; // en ventana (embed) no hay header: el botón lo pone sap-nav.js en el título del modal
    var cfg = JSON.parse(data.textContent);
    var root = null, spot, card, steps = [], i = 0, homeTab = null, homeBtn = null, moved = false, raf = 0;

    /* Botón de una pestaña propia de la pantalla (p. ej. la cotización), cuyo panel no usa SAP.tabs. */
    function tabButton(panel) {
        return panel.getAttribute('role') === 'tabpanel' && !panel.hasAttribute('data-sap-tab-panel')
            ? document.getElementById(panel.getAttribute('aria-labelledby')) : null;
    }

    /* El elemento sirve si nada lo oculta, salvo la pestaña en la que vive. */
    function usable(el) {
        var inTab = false;
        for (var n = el; n && n !== document.body; n = n.parentElement) {
            if (!n.hidden) continue;
            var tb = tabButton(n);
            if (tb ? !tb.getClientRects().length : !n.hasAttribute('data-sap-tab-panel')) return false;
            inTab = true;
        }
        return inTab || el.getClientRects().length > 0;
    }
    function find(step) {
        var list = step.col
            ? Array.prototype.filter.call(document.querySelectorAll('[data-grid] thead th[data-ci]'), function (th) { return th.textContent.trim().indexOf(step.col) === 0; })
            : Array.prototype.slice.call(document.querySelectorAll(step.sel));
        return list.filter(usable)[0] || null;
    }
    /* Lo que se ilumina: «show», si ya está a la vista (aparece al abrir la pestaña de «sel»), o el elemento del paso. */
    function target(step) {
        var s = step.show && document.querySelector(step.show);
        return s && s.getClientRects().length ? s : find(step);
    }
    function free(step) { return !step.sel && !step.col; }

    function build() {
        root = document.createElement('div');
        root.className = 'sap-backdrop sap-tour';
        root.innerHTML = '<div class="sap-tour__spot"></div>' +
            '<div class="sap-tour__card" role="dialog" aria-modal="true" aria-labelledby="sapTourT" aria-describedby="sapTourD">' +
            '<div class="sap-tour__top"><span class="sap-tour__n"></span><button type="button" class="sap-tour__x" data-t="close" aria-label="Cerrar el recorrido">×</button></div>' +
            '<div aria-live="polite"><h2 class="sap-tour__t" id="sapTourT"></h2><p class="sap-tour__d" id="sapTourD"></p></div>' +
            '<div class="sap-tour__foot"><button type="button" class="sap-tour__b" data-t="prev">Anterior</button>' +
            '<a class="sap-tour__b" data-t="go" hidden></a><button type="button" class="sap-tour__b is-main" data-t="next"></button></div></div>';
        document.body.appendChild(root);
        spot = root.querySelector('.sap-tour__spot');
        card = root.querySelector('.sap-tour__card');
        root.addEventListener('click', function (e) {
            var t = e.target.closest('[data-t]');
            if (!t) return;
            var a = t.getAttribute('data-t');
            if (a === 'close') close();
            else if (a === 'prev') go(i - 1);
            else if (a === 'next') { if (i === steps.length - 1) close(); else go(i + 1); }
        });
    }

    function place() {
        if (!root) return;
        var step = steps[i], el = free(step) ? null : target(step);
        var W = document.documentElement.clientWidth, H = window.innerHeight, m = 12, gap = 14;
        var cw = card.offsetWidth, ch = card.offsetHeight;
        spot.classList.toggle('is-none', !el);
        if (!el) {
            spot.style.cssText = 'top:50%;left:50%;width:0;height:0';
            card.style.left = Math.max(m, (W - cw) / 2) + 'px';
            card.style.top = Math.max(m, (H - ch) / 2) + 'px';
            return;
        }
        var r = el.getBoundingClientRect(), pad = 6;
        var top = Math.max(4, r.top - pad), left = Math.max(4, r.left - pad);
        var bottom = Math.min(H - 4, r.bottom + pad), right = Math.min(W - 4, r.right + pad);
        spot.style.cssText = 'top:' + top + 'px;left:' + left + 'px;width:' + Math.max(0, right - left) + 'px;height:' + Math.max(0, bottom - top) + 'px';
        var x = Math.min(Math.max(m, left), W - cw - m), y;
        if (bottom + gap + ch <= H - m) y = bottom + gap;
        else if (top - gap - ch >= m) y = top - gap - ch;
        else {
            y = Math.min(Math.max(m, top), H - ch - m);
            if (right + gap + cw <= W - m) x = right + gap;
            else if (left - gap - cw >= m) x = left - gap - cw;
            else { x = W - cw - m; y = H - ch - m; }
        }
        card.style.left = x + 'px';
        card.style.top = y + 'px';
    }
    function later() { cancelAnimationFrame(raf); raf = requestAnimationFrame(place); }

    function go(n) {
        if (n < 0 || n >= steps.length) return;
        i = n;
        var step = steps[i], el = free(step) ? null : find(step), last = i === steps.length - 1;
        if (el) {
            var panel = el.closest('[data-sap-tab-panel]');
            if (panel && panel.hidden && SAP.tabs) { SAP.tabs.show(panel.getAttribute('data-sap-tab-panel'), { silentUrl: true }); moved = true; }
            var own = el.closest('[role="tabpanel"][hidden]'), tb = own && tabButton(own);
            if (tb) {
                if (!homeBtn) homeBtn = tb.parentElement.querySelector('[role="tab"][aria-selected="true"]');
                tb.click();
            }
            target(step).scrollIntoView({ block: 'center', inline: 'nearest' });
        }
        card.querySelector('.sap-tour__n').textContent = 'Paso ' + (i + 1) + ' de ' + steps.length;
        card.querySelector('.sap-tour__t').textContent = step.title;
        card.querySelector('.sap-tour__d').textContent = step.text;
        card.querySelector('[data-t="prev"]').hidden = i === 0;
        var link = card.querySelector('[data-t="go"]');
        link.hidden = !(last && cfg.next);
        if (!link.hidden) { link.textContent = cfg.next.label; link.href = cfg.next.url; }
        var next = card.querySelector('[data-t="next"]');
        next.textContent = last ? 'Terminar' : 'Siguiente';
        place();
        next.focus({ preventScroll: true });
    }

    function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); return; }
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); e.stopPropagation(); go(i + (e.key === 'ArrowRight' ? 1 : -1)); return; }
        if (e.key !== 'Tab') return;
        var f = Array.prototype.filter.call(card.querySelectorAll('button, a'), function (b) { return !b.hidden; });
        var k = f.indexOf(document.activeElement) + (e.shiftKey ? -1 : 1);
        e.preventDefault();
        f[(k + f.length) % f.length].focus();
    }

    function open() {
        if (root || document.querySelector('.sap-backdrop')) return;
        if (window.SAP_NAV) window.SAP_NAV.close();
        steps = cfg.steps.filter(function (s) { return free(s) || find(s); });
        if (!steps.length) return;
        homeTab = SAP.tabs ? SAP.tabs.current() : null;
        moved = false;
        homeBtn = null;
        build();
        document.addEventListener('keydown', onKey, true);
        window.addEventListener('resize', later);
        window.addEventListener('scroll', later, true);
        go(0);
    }
    function close() {
        if (!root) return;
        document.removeEventListener('keydown', onKey, true);
        window.removeEventListener('resize', later);
        window.removeEventListener('scroll', later, true);
        root.remove(); root = null;
        if (moved && homeTab) SAP.tabs.show(homeTab, { silentUrl: true });
        if (homeBtn) homeBtn.click();
        window.scrollTo(0, 0);
        if (btn) btn.focus({ preventScroll: true });
    }

    if (btn) btn.addEventListener('click', open);
    SAP.tour = { open: open, close: close };

    /* Llegó desde el recorrido de otra pantalla: sigue aquí, cuando la página terminó de cargar y la hoja ya tiene sus filas. */
    var url = new URL(window.location.href);
    if (url.searchParams.get('recorrido') === '1') {
        url.searchParams.delete('recorrido');
        history.replaceState(history.state, '', url.toString());
        var tries = 0;
        (function wait() {
            var grid = document.querySelector('[data-grid]');
            if ((document.readyState !== 'complete' || (grid && !grid.querySelector('tbody a'))) && tries++ < 30) { setTimeout(wait, 100); return; }
            open();
        })();
    }
})();
