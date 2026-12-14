/*
 * Pedidos v2 · Ver — la barra de acciones no se desborda: los botones que no caben (de derecha a
 * izquierda, sin tocar el principal ni los de solo ícono) pasan a un menú «Más ▾» del mismo estilo
 * que los menús de la barra SAP. Cada opción hace clic en el botón original oculto, así que sus
 * reglas (deshabilitado, tooltip, diálogos) siguen siendo las mismas. Se recalcula al cambiar el
 * ancho y cuando otro script cambia los botones (p. ej. «Generar CxC» → «Abrir CxC»). 13 dic 2026.
 */
(function () {
    'use strict';
    var MORE = 'ov-more';
    var bar = null, moreBtn = null, busy = false, timer = null, crumbs = null;

    function actionBtns() {
        return Array.prototype.slice.call(bar.querySelectorAll(':scope > button[data-sap-action]'));
    }
    function candidates() {
        return actionBtns().filter(function (b) {
            var id = b.getAttribute('data-sap-action');
            return id !== MORE && !b.classList.contains('sap-btn--primary') && !b.classList.contains('sap-btn--icon');
        });
    }
    function label(b) {
        var l = b.querySelector('.sap-btn__label');
        return (l ? l.textContent : b.getAttribute('aria-label') || '').trim();
    }
    function iconPath(b) {
        var p = b.querySelector('svg path');
        return p ? p.getAttribute('d') : '';
    }
    function ensureMore() {
        if (moreBtn && moreBtn.parentNode === bar) return moreBtn;
        moreBtn = document.createElement('button');
        moreBtn.type = 'button';
        moreBtn.className = 'sap-btn ov-more';
        moreBtn.setAttribute('data-sap-action', MORE);
        moreBtn.setAttribute('data-sap-enabled', 'true');
        moreBtn.setAttribute('data-sap-tip', 'Más acciones');
        moreBtn.setAttribute('aria-haspopup', 'menu');
        moreBtn.setAttribute('aria-expanded', 'false');
        moreBtn.innerHTML = '<span class="sap-btn__label">Más</span>' +
            '<svg class="sap-btn__caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
        // Va después del último botón con texto (antes de Historial / Actualizar / Imprimir).
        var c = candidates();
        var last = c[c.length - 1];
        if (last && last.nextSibling) bar.insertBefore(moreBtn, last.nextSibling); else bar.appendChild(moreBtn);
        return moreBtn;
    }
    // Los botones no se encogen (CSS): caben si su ancho natural deja al menos 150 px para la ruta.
    function overflowing() {
        var nav = bar.parentNode, cs = getComputedStyle(nav);
        var avail = nav.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight) - (document.querySelector('.sap-actionbar__crumbs') ? 158 : 0);
        return bar.scrollWidth > avail + 1;
    }
    function tidySeps() {
        // Un separador sobra si no tiene un botón visible antes y después dentro de la barra.
        var kids = Array.prototype.slice.call(bar.children);
        kids.forEach(function (k, i) {
            if (!k.classList.contains('sap-actionbar__sep')) return;
            k.style.display = '';
            var prev = null, next = null, j;
            for (j = i - 1; j >= 0; j--) { if (kids[j].style.display !== 'none') { prev = kids[j]; break; } }
            for (j = i + 1; j < kids.length; j++) { if (kids[j].style.display !== 'none') { next = kids[j]; break; } }
            if (!prev || !next || prev.classList.contains('sap-actionbar__sep') || next.classList.contains('sap-actionbar__sep')) k.style.display = 'none';
        });
    }
    function fit() {
        if (!bar || busy) return;
        busy = true;
        try {
            // Se mide con la ruta en su ancho mínimo: los botones tienen prioridad y la ruta toma lo que sobre.
            crumbs = document.querySelector('.sap-actionbar__crumbs');
            if (crumbs) crumbs.style.maxWidth = '150px';
            actionBtns().forEach(function (b) { if (b.hasAttribute('data-ov-hidden')) { b.style.display = ''; b.removeAttribute('data-ov-hidden'); } });
            var more = ensureMore();
            more.style.display = 'none';
            tidySeps();
            if (overflowing()) {
                more.style.display = '';
                var c = candidates();
                while (overflowing() && c.length) {
                    var b = c.pop();
                    b.style.display = 'none';
                    b.setAttribute('data-ov-hidden', '');
                    tidySeps();
                }
            }
            var hidden = actionBtns().filter(function (b) { return b.hasAttribute('data-ov-hidden'); });
            more.style.display = hidden.length ? '' : 'none';
            more.setAttribute('data-sap-menu', JSON.stringify(hidden.map(function (b) {
                return [b.getAttribute('data-sap-action'), label(b), b.getAttribute('data-sap-shortcut') || '', iconPath(b), b.disabled];
            })));
            more.setAttribute('data-sap-tip', hidden.length ? 'Más acciones: ' + hidden.map(label).join(', ') : 'Más acciones');
            tidySeps();
        } finally {
            if (crumbs) crumbs.style.maxWidth = '';
            busy = false;
        }
    }
    function later() { clearTimeout(timer); timer = setTimeout(fit, 60); }

    document.addEventListener('sap:action', function (e) {
        if (!e.detail || e.detail.id !== MORE || !e.detail.menuId) return;
        var b = bar && bar.querySelector('[data-sap-action="' + e.detail.menuId + '"]');
        if (b && !b.disabled) b.click();
    });

    function start() {
        bar = document.querySelector('.sap-actionbar__buttons');
        if (!bar) return;
        fit();
        window.addEventListener('resize', later);
        // Otros scripts agregan botones o cambian su texto / estado.
        new MutationObserver(function () { if (!busy) later(); })
            .observe(bar, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['disabled', 'class'] });
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(later);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
