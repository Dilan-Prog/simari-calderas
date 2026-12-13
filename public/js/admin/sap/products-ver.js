/*
 * Producto en modo ver (objeto de solo lectura) — Productos v2 · ProductoVer.dc.html.
 * - Pestañas en el cliente con ?tab= en la URL (history.replaceState) y ←/→/Inicio/Fin en la lista.
 * - Mosaicos de «Datos clave» y portada → su pestaña.
 * - Acciones de la barra: Copiar (crear a partir de este), Actualizar, Imprimir, Vista previa (tienda en otra pestaña).
 *   Eliminar lo atiende products-delete.js (diálogo de partials/delete-dialog).
 * Depende de sap-shell.js (window.SAP). Configuración: window.SAP_VER_CONFIG.
 */
(function () {
    'use strict';
    if (window.SAP_VER) return;

    var C = window.SAP_VER_CONFIG || {};
    var root = document.getElementById('pvRoot');
    if (!root) return;

    function say(text, tone) { if (window.SAP && SAP.status) SAP.status(text, tone || 'info', { timeout: 6000 }); }
    function tabs() { return Array.prototype.slice.call(document.querySelectorAll('[data-pv-tab]')); }
    function labelOf(key) {
        var t = (C.tabs || []).filter(function (x) { return x.key === key; })[0];
        return t ? t.label : key;
    }

    function setTab(key, opts) {
        opts = opts || {};
        var found = false;
        tabs().forEach(function (b) {
            var on = b.getAttribute('data-pv-tab') === key;
            if (on) found = true;
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            b.tabIndex = on ? 0 : -1;
            if (on && opts.focus) b.focus();
        });
        if (!found) return;
        Array.prototype.forEach.call(root.querySelectorAll('[data-pv-panel]'), function (p) {
            p.hidden = p.getAttribute('data-pv-panel') !== key;
        });
        try {
            var u = new URL(window.location.href);
            u.searchParams.set('tab', key);
            history.replaceState(history.state, '', u.toString());
        } catch (e) { /* URL no disponible: solo cambia la vista */ }
        if (window.SAP && SAP.statusMeta) SAP.statusMeta('Modo ver');
        if (!opts.silent) say('Pestaña: ' + labelOf(key), 'info');
    }

    // Clic en pestañas, mosaicos y portada
    document.addEventListener('click', function (e) {
        var t = e.target.closest && e.target.closest('[data-pv-tab]');
        if (t) { e.preventDefault(); setTab(t.getAttribute('data-pv-tab')); return; }
        var g = e.target.closest && e.target.closest('[data-pv-goto]');
        if (g) {
            e.preventDefault();
            setTab(g.getAttribute('data-pv-goto'));
            var bar = document.querySelector('.pv-tabsrow');
            if (bar && bar.scrollIntoView) bar.scrollIntoView({ block: 'nearest' });
        }
    });

    // Teclado en la lista de pestañas (patrón WAI-ARIA)
    document.addEventListener('keydown', function (e) {
        var t = e.target.closest && e.target.closest('[data-pv-tab]');
        if (!t) return;
        var list = tabs();
        var i = list.indexOf(t);
        var n = null;
        if (e.key === 'ArrowRight') n = (i + 1) % list.length;
        else if (e.key === 'ArrowLeft') n = (i - 1 + list.length) % list.length;
        else if (e.key === 'Home') n = 0;
        else if (e.key === 'End') n = list.length - 1;
        if (n === null) return;
        e.preventDefault();
        setTab(list[n].getAttribute('data-pv-tab'), { focus: true });
    });

    // Acciones de la barra
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        switch (id) {
            case 'copy':
                if (!C.copyUrl) { say('Copiar no está disponible', 'warn'); return; }
                e.preventDefault && e.preventDefault();
                window.location.href = C.copyUrl;
                break;
            case 'refresh':
                e.preventDefault && e.preventDefault();
                window.location.reload();
                break;
            case 'print':
                e.preventDefault && e.preventDefault();
                window.print();
                break;
            case 'preview':
                e.preventDefault && e.preventDefault();
                if (C.storeUrl) window.open(C.storeUrl, '_blank', 'noopener');
                else say('El producto no tiene página en la tienda', 'warn');
                break;
        }
    });

    // Chip «Solo lectura» junto a la ruta, como en el diseño
    var tpl = document.getElementById('pvReadOnlyChip');
    var crumbs = document.querySelector('.sap-actionbar__crumbs');
    if (tpl && crumbs && !crumbs.querySelector('.pv-ro') && tpl.content) {
        crumbs.insertBefore(tpl.content.cloneNode(true), crumbs.firstChild);
    }

    // Eliminar: el diálogo toma el id del producto de #sapDeleteConfig; si la vista no lo trae, se lo damos.
    var del = document.getElementById('sapDeleteConfig');
    if (del && !del.getAttribute('data-product-id') && C.id) del.setAttribute('data-product-id', String(C.id));

    window.SAP_VER = { setTab: setTab };
})();
