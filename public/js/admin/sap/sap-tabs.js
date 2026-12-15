/*
 * Capa SAP — pestañas compactas. Paneles [data-sap-tab-panel="clave"].
 * ?tab= en la URL (replaceState) y última pestaña recordada por página.
 * API: SAP.tabs.show(clave), SAP.tabs.current(), SAP.tabs.setBadge(clave, {type, value}).
 * Evento: document 'sap:tab' {key}.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.tabs) return;

    function bar() { return document.querySelector('[data-sap-tabs]'); }
    function storeKey(b) { var k = b && b.getAttribute('data-page-key'); return k ? 'sap-tab:' + k : null; }

    function show(key, opts) {
        opts = opts || {};
        var b = bar();
        if (!b) return;
        var btn = b.querySelector('[data-sap-tab="' + key + '"]');
        if (!btn) return;
        b.querySelectorAll('[data-sap-tab]').forEach(function (t) {
            var on = t === btn;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
        });
        document.querySelectorAll('[data-sap-tab-panel]').forEach(function (p) {
            var on = p.getAttribute('data-sap-tab-panel') === key;
            p.hidden = !on;
            p.classList.add('sap-tabpanel');
            p.setAttribute('role', 'tabpanel');
            if (on) p.setAttribute('aria-labelledby', 'sap-tab-' + key);
        });
        b.setAttribute('data-active', key);
        if (!opts.silentUrl) {
            try {
                var u = new URL(window.location.href);
                u.searchParams.set('tab', key);
                history.replaceState(history.state, '', u.toString());
            } catch (e) {}
        }
        var sk = storeKey(b);
        if (sk) try { localStorage.setItem(sk, key); } catch (e) {}
        if (btn.scrollIntoView) btn.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        document.dispatchEvent(new CustomEvent('sap:tab', { detail: { key: key } }));
    }

    function setBadge(key, badge) {
        var b = bar();
        if (!b) return;
        var el = b.querySelector('[data-sap-tab="' + key + '"] [data-sap-tab-badge]');
        if (!el) return;
        if (!badge || badge.type == null || (badge.type !== 'ok' && badge.type !== 'pending' && (badge.value == null || badge.value === '' || badge.value === 0))) {
            el.hidden = true; el.removeAttribute('data-type'); el.textContent = ''; el.removeAttribute('title'); return;
        }
        el.hidden = false;
        el.setAttribute('data-type', badge.type);
        el.textContent = badge.type === 'ok' ? '✓' : (badge.type === 'pending' ? '' : String(badge.value));
        if (badge.title) el.setAttribute('title', badge.title); else el.removeAttribute('title');
    }

    /* Contador aparte del estado (✓ / punto / errores): solo existe en pestañas que lo declaran con 'count'. */
    function setCount(key, n) {
        var b = bar();
        if (!b) return;
        var el = b.querySelector('[data-sap-tab="' + key + '"] [data-sap-tab-count]');
        if (!el) return;
        n = parseInt(n, 10) || 0;
        el.hidden = n <= 0;
        el.textContent = n > 0 ? String(n) : '';
    }

    SAP.tabs = {
        show: show,
        setBadge: setBadge,
        setCount: setCount,
        current: function () { var b = bar(); return b ? b.getAttribute('data-active') : null; }
    };

    document.addEventListener('click', function (e) {
        var t = e.target.closest && e.target.closest('[data-sap-tab]');
        if (!t) return;
        e.preventDefault();
        show(t.getAttribute('data-sap-tab'));
    });
    document.addEventListener('keydown', function (e) {
        var t = e.target.closest && e.target.closest('[data-sap-tab]');
        if (!t) return;
        var all = Array.prototype.slice.call(t.parentNode.querySelectorAll('[data-sap-tab]'));
        var i = all.indexOf(t), n = null;
        if (e.key === 'ArrowRight') n = all[(i + 1) % all.length];
        else if (e.key === 'ArrowLeft') n = all[(i - 1 + all.length) % all.length];
        else if (e.key === 'Home') n = all[0];
        else if (e.key === 'End') n = all[all.length - 1];
        if (n) { e.preventDefault(); n.focus(); show(n.getAttribute('data-sap-tab')); }
    });

    function init() {
        var b = bar();
        if (!b) return;
        var key = b.getAttribute('data-active');
        if (b.getAttribute('data-from-url') !== '1') {
            var sk = storeKey(b);
            var saved = null;
            if (sk) try { saved = localStorage.getItem(sk); } catch (e) {}
            if (saved && b.querySelector('[data-sap-tab="' + saved + '"]')) key = saved;
        }
        if (key) show(key, { silentUrl: b.getAttribute('data-from-url') !== '1' && !new URL(window.location.href).searchParams.get('tab') });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
