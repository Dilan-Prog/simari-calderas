/*
 * Capa SAP — shell compartido (barra de acciones, selección, barra de estado,
 * avisos, cambios sin guardar, confirmaciones y diálogos). Sin frameworks.
 * Expone window.SAP. Contrato: side-session-notes/contratos-sap-productos.md.
 */
(function () {
    'use strict';
    if (window.SAP && window.SAP.__shell) return;
    var SAP = window.SAP = window.SAP || {};
    SAP.__shell = true;

    // ---------- utilidades ----------
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function el(tag, attrs, html) {
        var n = document.createElement(tag);
        if (attrs) Object.keys(attrs).forEach(function (k) {
            if (k === 'class') n.className = attrs[k];
            else if (k === 'text') n.textContent = attrs[k];
            else if (attrs[k] != null) n.setAttribute(k, attrs[k]);
        });
        if (html != null) n.innerHTML = html;
        return n;
    }
    function emit(name, detail) {
        var ev = new CustomEvent(name, { detail: detail, cancelable: true });
        document.dispatchEvent(ev);
        return ev;
    }
    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function hhmm(d) { d = d || new Date(); return pad(d.getHours()) + ':' + pad(d.getMinutes()); }
    SAP.util = { esc: esc, el: el, emit: emit, csrf: csrf, hhmm: hhmm };

    /** fetch con CSRF y JSON. Devuelve {ok, status, data}. */
    SAP.fetchJson = function (url, opts) {
        opts = opts || {};
        var headers = Object.assign({ 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() }, opts.headers || {});
        var body = opts.body;
        if (body && !(body instanceof FormData) && typeof body !== 'string') {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(body);
        }
        return fetch(url, { method: opts.method || 'GET', headers: headers, body: body, credentials: 'same-origin' })
            .then(function (r) {
                return r.text().then(function (t) {
                    var data = null;
                    try { data = t ? JSON.parse(t) : null; } catch (e) { data = { message: t }; }
                    return { ok: r.ok, status: r.status, data: data };
                });
            });
    };

    // ---------- selección ----------
    var selected = [];
    SAP.selection = {
        set: function (ids) {
            selected = (ids || []).slice();
            evaluateActions();
            emit('sap:selection', { ids: selected.slice() });
        },
        get: function () { return selected.slice(); },
        count: function () { return selected.length; }
    };

    // ---------- barra de acciones ----------
    var forced = {}; // id -> bool (setEnabled manual)
    function actionButtons(id) {
        return Array.prototype.slice.call(document.querySelectorAll('[data-sap-action="' + id + '"]'));
    }
    function evaluateActions() {
        var n = selected.length;
        document.querySelectorAll('[data-sap-action]').forEach(function (b) {
            var id = b.getAttribute('data-sap-action');
            var rule = b.getAttribute('data-sap-enabled') || 'true';
            var on;
            if (Object.prototype.hasOwnProperty.call(forced, id)) on = forced[id];
            else if (rule === 'one') on = n === 1;
            else if (rule === 'many') on = n >= 2;
            else if (rule === 'any') on = n >= 1;
            else on = rule !== 'false';
            b.disabled = !on;
            b.setAttribute('aria-disabled', on ? 'false' : 'true');
        });
    }
    SAP.actions = {
        setEnabled: function (id, on) { forced[id] = !!on; evaluateActions(); },
        reset: function (id) { delete forced[id]; evaluateActions(); },
        setBadge: function (id, text) {
            actionButtons(id).forEach(function (b) {
                var badge = b.querySelector('.sap-btn__badge');
                if (text == null || text === '') { if (badge) badge.remove(); return; }
                if (!badge) { badge = el('span', { class: 'sap-btn__badge' }); b.appendChild(badge); }
                badge.textContent = text;
            });
        },
        setLabel: function (id, text) {
            actionButtons(id).forEach(function (b) {
                var l = b.querySelector('.sap-btn__label');
                if (l) l.textContent = text;
            });
        },
        trigger: function (id, menuId) { runAction(id, menuId); },
        evaluate: evaluateActions
    };

    function runAction(id, menuId) {
        var b = actionButtons(id)[0];
        if (b && b.disabled) return;
        var href = b && b.getAttribute('data-sap-href');
        if (href && !menuId) { navigate(href); return; }
        emit('sap:action', { id: id, menuId: menuId || null });
    }

    var openMenu = null;
    function closeMenu() { if (openMenu) { openMenu.remove(); openMenu = null; } }
    function showMenu(btn) {
        closeMenu();
        var items = [];
        try { items = JSON.parse(btn.getAttribute('data-sap-menu') || '[]'); } catch (e) { items = []; }
        var ul = el('ul', { class: 'sap-menu', role: 'menu' });
        items.forEach(function (it) {
            var li = el('li');
            var mb = el('button', { type: 'button', role: 'menuitem', 'data-menu-id': it[0] });
            mb.textContent = it[1];
            mb.addEventListener('click', function () { closeMenu(); runAction(btn.getAttribute('data-sap-action'), it[0]); });
            li.appendChild(mb); ul.appendChild(li);
        });
        document.body.appendChild(ul);
        var r = btn.getBoundingClientRect();
        ul.style.left = (r.left + window.scrollX) + 'px';
        ul.style.top = (r.bottom + window.scrollY + 4) + 'px';
        ul.style.position = 'absolute';
        openMenu = ul;
        var first = ul.querySelector('button'); if (first) first.focus();
        ul.addEventListener('keydown', function (e) {
            var bs = Array.prototype.slice.call(ul.querySelectorAll('button'));
            var i = bs.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') { e.preventDefault(); (bs[i + 1] || bs[0]).focus(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); (bs[i - 1] || bs[bs.length - 1]).focus(); }
            else if (e.key === 'Escape') { closeMenu(); btn.focus(); }
        });
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-sap-action]');
        if (openMenu && !(e.target.closest && e.target.closest('.sap-menu'))) closeMenu();
        if (!b || b.disabled) return;
        e.preventDefault();
        if (b.hasAttribute('data-sap-menu')) { showMenu(b); return; }
        runAction(b.getAttribute('data-sap-action'));
    });

    // Tooltips con atajo
    var tip = null;
    document.addEventListener('mouseover', function (e) {
        var t = e.target.closest && e.target.closest('[data-sap-tip]');
        if (!t) return;
        if (!tip) { tip = el('div', { class: 'sap-tooltip', role: 'tooltip' }); document.body.appendChild(tip); }
        var sc = t.getAttribute('data-sap-shortcut');
        tip.innerHTML = esc(t.getAttribute('data-sap-tip')) + (sc ? '<kbd class="sap-kbd">' + esc(sc) + '</kbd>' : '');
        tip.style.display = 'block';
        var r = t.getBoundingClientRect();
        tip.style.left = Math.max(4, Math.min(window.innerWidth - tip.offsetWidth - 4, r.left)) + 'px';
        tip.style.top = (r.bottom + 6) + 'px';
    });
    document.addEventListener('mouseout', function (e) {
        var t = e.target.closest && e.target.closest('[data-sap-tip]');
        if (t && tip) tip.style.display = 'none';
    });

    // ---------- atajos ----------
    function normCombo(e) {
        var k = e.key;
        if (k === ' ') k = 'Space';
        if (k === 'Delete') k = 'Supr';
        if (k === 'ArrowLeft') k = '←';
        if (k === 'ArrowRight') k = '→';
        if (k.length === 1) k = k.toUpperCase();
        var parts = [];
        if (e.ctrlKey || e.metaKey) parts.push('Ctrl');
        if (e.altKey) parts.push('Alt');
        if (e.shiftKey) parts.push('Shift');
        parts.push(k);
        return parts.join('+');
    }
    function normShortcut(s) {
        return String(s).split('+').map(function (p) {
            p = p.trim();
            if (/^(del|delete|supr)$/i.test(p)) return 'Supr';
            if (/^(ctrl|cmd)$/i.test(p)) return 'Ctrl';
            if (/^alt$/i.test(p)) return 'Alt';
            if (/^shift$/i.test(p)) return 'Shift';
            return p.length === 1 ? p.toUpperCase() : p;
        }).join('+');
    }
    function inEditable(t) {
        if (!t) return false;
        var tag = (t.tagName || '').toLowerCase();
        return tag === 'input' || tag === 'textarea' || tag === 'select' || t.isContentEditable;
    }
    document.addEventListener('keydown', function (e) {
        if (e.defaultPrevented) return;
        if (document.querySelector('.sap-backdrop')) return; // un diálogo abierto atiende sus teclas
        var combo = normCombo(e);
        var hasMod = e.ctrlKey || e.metaKey || e.altKey;
        var isFKey = /^F\d+$/.test(e.key);
        if (inEditable(e.target) && !hasMod && !isFKey && combo !== 'Supr') return;
        if (inEditable(e.target) && combo === 'Supr') return;
        var btns = document.querySelectorAll('[data-sap-action][data-sap-shortcut]');
        for (var i = 0; i < btns.length; i++) {
            var b = btns[i];
            var list = b.getAttribute('data-sap-shortcut').split('/').map(normShortcut);
            if (list.indexOf(combo) !== -1) {
                e.preventDefault();
                if (!b.disabled) runAction(b.getAttribute('data-sap-action'));
                return;
            }
        }
    });

    // ---------- barra de estado ----------
    function statusEl() { return document.querySelector('[data-sap-statusbar]'); }
    var statusTimer = null;
    SAP.status = function (message, tone, opts) {
        opts = opts || {};
        var bar = statusEl();
        if (!bar) return;
        tone = tone || 'info';
        bar.setAttribute('data-tone', tone);
        var txt = bar.querySelector('[data-sap-status-text]');
        var acts = bar.querySelector('[data-sap-status-actions]');
        txt.textContent = message || '';
        txt.title = message || '';
        acts.innerHTML = '';
        (opts.actions || []).forEach(function (a) {
            var b = el('button', { type: 'button', class: 'sap-statusbar__link' });
            b.textContent = a.label;
            b.addEventListener('click', function (ev) { ev.preventDefault(); a.onClick && a.onClick(); });
            acts.appendChild(b);
        });
        var sync = bar.querySelector('[data-sap-status-time]');
        if (sync) sync.textContent = hhmm();
        clearTimeout(statusTimer);
        if (opts.timeout) statusTimer = setTimeout(function () { SAP.status('', 'info'); }, opts.timeout);
    };

    // ---------- avisos ----------
    function toastHost() {
        var h = document.querySelector('.sap-toasts');
        if (!h) { h = el('div', { class: 'sap-toasts', 'aria-live': 'polite' }); document.body.appendChild(h); }
        return h;
    }
    SAP.toast = function (message, opts) {
        opts = opts || {};
        var t = el('div', { class: 'sap-toast', 'data-tone': opts.tone || 'info', role: 'status' });
        t.appendChild(el('span', { class: 'sap-toast__text', text: message }));
        if (opts.action) {
            var a = el('button', { type: 'button', class: 'sap-toast__action' });
            a.textContent = opts.action.label;
            a.addEventListener('click', function () { close(); opts.action.onClick && opts.action.onClick(); });
            t.appendChild(a);
        }
        var x = el('button', { type: 'button', class: 'sap-toast__close', 'aria-label': 'Cerrar' }, '&times;');
        x.addEventListener('click', close);
        t.appendChild(x);
        toastHost().appendChild(t);
        var timer = setTimeout(close, opts.timeout == null ? 8000 : opts.timeout);
        function close() { clearTimeout(timer); if (t.parentNode) t.parentNode.removeChild(t); }
        return { close: close, el: t };
    };

    // ---------- diálogos ----------
    var dialogStack = [];
    function focusables(root) {
        return Array.prototype.slice.call(root.querySelectorAll('button:not([disabled]), [href], input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
            .filter(function (n) { return n.offsetParent !== null; });
    }
    /**
     * SAP.dialog.open({title, content, width, buttons:[{label, primary, danger, onClick}], onClose, layer:'dialog'|'f4'|'confirm', className, hint})
     * onClick(handle) puede devolver false para dejar el diálogo abierto.
     */
    SAP.dialog = {
        open: function (o) {
            o = o || {};
            var layer = o.layer || 'dialog';
            var prevFocus = document.activeElement;
            var back = el('div', { class: 'sap-backdrop' + (layer !== 'dialog' ? ' sap-backdrop--' + layer : '') });
            var dlg = el('div', { class: 'sap-dialog' + (o.className ? ' ' + o.className : ''), role: layer === 'confirm' ? 'alertdialog' : 'dialog', 'aria-modal': 'true' });
            if (o.width) dlg.style.width = typeof o.width === 'number' ? o.width + 'px' : o.width;
            var titleId = 'sapdlg' + Math.random().toString(36).slice(2, 8);
            dlg.setAttribute('aria-labelledby', titleId);
            var head = el('div', { class: 'sap-dialog__head' });
            head.appendChild(el('h2', { class: 'sap-dialog__title', id: titleId, text: o.title || '' }));
            if (o.hint) head.appendChild(el('span', { class: 'sap-dialog__hint', text: o.hint }));
            var x = el('button', { type: 'button', class: 'sap-dialog__x', 'aria-label': 'Cerrar' }, '&times;');
            head.appendChild(x);
            dlg.appendChild(head);
            var body = el('div', { class: 'sap-dialog__body' });
            if (typeof o.content === 'string') body.innerHTML = o.content;
            else if (o.content) body.appendChild(o.content);
            dlg.appendChild(body);
            var foot = null;
            var handle = { el: dlg, body: body, backdrop: back, close: close, footer: null, buttons: {} };
            if (o.buttons && o.buttons.length) {
                foot = el('div', { class: 'sap-dialog__foot' });
                var left = el('div', { class: 'sap-dialog__foot-left' });
                foot.appendChild(left);
                o.buttons.forEach(function (bd, i) {
                    var cls = 'sap-btn ' + (bd.primary ? 'sap-btn--primary' : 'sap-btn--ghost') + (bd.danger ? ' sap-btn--danger' + (bd.primary ? ' sap-btn--filled' : '') : '');
                    var b = el('button', { type: 'button', class: cls });
                    b.textContent = bd.label;
                    if (bd.disabled) b.disabled = true;
                    b.addEventListener('click', function () {
                        var r = bd.onClick ? bd.onClick(handle) : undefined;
                        if (r && typeof r.then === 'function') {
                            b.disabled = true;
                            r.then(function (v) { b.disabled = false; if (v !== false) close(); }, function () { b.disabled = false; });
                        } else if (r !== false) close();
                    });
                    handle.buttons[bd.id || ('b' + i)] = b;
                    (bd.left ? left : foot).appendChild(b);
                });
                dlg.appendChild(foot);
                handle.footer = foot;
            }
            back.appendChild(dlg);
            document.body.appendChild(back);
            dialogStack.push(handle);
            var closed = false;
            function close(reason) {
                if (closed) return; closed = true;
                if (back.parentNode) back.parentNode.removeChild(back);
                var i = dialogStack.indexOf(handle); if (i !== -1) dialogStack.splice(i, 1);
                if (prevFocus && prevFocus.focus) { try { prevFocus.focus(); } catch (e) {} }
                if (o.onClose) o.onClose(reason);
            }
            x.addEventListener('click', function () { close('x'); });
            back.addEventListener('mousedown', function (e) { if (e.target === back && o.closeOnBackdrop !== false) close('backdrop'); });
            dlg.addEventListener('keydown', function (e) {
                if (dialogStack[dialogStack.length - 1] !== handle) return;
                if (e.key === 'Escape' && !e.defaultPrevented) { e.preventDefault(); e.stopPropagation(); close('esc'); }
                else if (e.key === 'Tab') {
                    var f = focusables(dlg); if (!f.length) return;
                    var first = f[0], last = f[f.length - 1];
                    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
                }
            });
            setTimeout(function () {
                var auto = dlg.querySelector('[autofocus]') || focusables(body)[0] || (foot && foot.querySelector('.sap-btn--primary')) || x;
                try { auto.focus(); } catch (e) {}
            }, 0);
            return handle;
        },
        top: function () { return dialogStack[dialogStack.length - 1] || null; }
    };

    /** SAP.confirm({title, message, confirmLabel, cancelLabel, danger, requireText}) → Promise<bool> */
    SAP.confirm = function (o) {
        o = o || {};
        return new Promise(function (resolve) {
            var done = false;
            var wrap = el('div');
            wrap.appendChild(el('p', { class: 'sap-confirm__msg', text: o.message || '' }));
            var input = null;
            if (o.requireText) {
                var lab = el('label', { class: 'sap-label' });
                lab.textContent = 'Escribe «' + o.requireText + '» para confirmar';
                input = el('input', { type: 'text', class: 'sap-input sap-confirm__input', autocomplete: 'off', autofocus: '' });
                wrap.appendChild(lab); wrap.appendChild(input);
            }
            var h = SAP.dialog.open({
                title: o.title || '¿Confirmar?', content: wrap, layer: 'confirm', className: 'sap-dialog--confirm',
                buttons: [
                    { id: 'cancel', label: o.cancelLabel || 'Cancelar', onClick: function () { done = true; resolve(false); } },
                    { id: 'ok', label: o.confirmLabel || 'Aceptar', primary: true, danger: !!o.danger, disabled: !!o.requireText, onClick: function () { done = true; resolve(true); } }
                ],
                onClose: function () { if (!done) resolve(false); }
            });
            if (input) {
                input.addEventListener('input', function () { h.buttons.ok.disabled = input.value.trim() !== String(o.requireText); });
                input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !h.buttons.ok.disabled) h.buttons.ok.click(); });
            }
        });
    };

    // ---------- cambios sin guardar ----------
    var dirty = false;
    var saveHandler = null;
    SAP.dirty = {
        set: function (v) {
            dirty = !!v;
            document.querySelectorAll('[data-sap-dirty-pill]').forEach(function (p) { p.hidden = !dirty; });
            emit('sap:dirty', { dirty: dirty });
        },
        get: function () { return dirty; },
        onSave: function (fn) { saveHandler = fn; }
    };
    window.addEventListener('beforeunload', function (e) {
        if (!dirty) return;
        e.preventDefault();
        e.returnValue = '';
    });

    /** «¿Desea guardar los cambios?» Sí / No / Cancelar → Promise<'yes'|'no'|'cancel'> */
    SAP.confirmSave = function (title) {
        return new Promise(function (resolve) {
            var done = false;
            var msg = el('p', { class: 'sap-confirm__msg' });
            msg.textContent = 'Tienes cambios sin guardar' + (title ? ' en «' + title + '»' : '') + '. «Sí» los guarda y continúa, «No» los descarta y «Cancelar» te deja aquí.';
            SAP.dialog.open({
                title: '¿Desea guardar los cambios?', content: msg, layer: 'confirm', className: 'sap-dialog--confirm',
                buttons: [
                    { id: 'cancel', label: 'Cancelar', left: true, onClick: function () { done = true; resolve('cancel'); } },
                    { id: 'no', label: 'No', onClick: function () { done = true; resolve('no'); } },
                    { id: 'yes', label: 'Sí', primary: true, onClick: function () { done = true; resolve('yes'); } }
                ],
                onClose: function () { if (!done) resolve('cancel'); }
            });
        });
    };

    /** Navega respetando cambios sin guardar. */
    function navigate(url) {
        if (!dirty) { window.location.href = url; return; }
        var title = (document.querySelector('[data-sap-title]') || {}).textContent || '';
        SAP.confirmSave(title.trim()).then(function (ans) {
            if (ans === 'cancel') return;
            if (ans === 'no') { SAP.dirty.set(false); window.location.href = url; return; }
            if (!saveHandler) { SAP.dirty.set(false); window.location.href = url; return; }
            Promise.resolve(saveHandler()).then(function (ok) {
                if (ok) { SAP.dirty.set(false); window.location.href = url; }
                else SAP.status('No se guardó: corrige los campos marcados antes de salir', 'bad');
            });
        });
    }
    SAP.navigate = navigate;

    // Ruta clicable y enlaces marcados respetan cambios sin guardar
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[data-sap-nav]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        if (!dirty) return;
        e.preventDefault();
        navigate(a.href);
    });

    // Buscar del header: abre el buscador de sap-nav.js (o la paleta Ctrl+K existente)
    document.addEventListener('click', function (e) {
        var s = e.target.closest && e.target.closest('[data-sap-search]');
        if (!s) return;
        e.preventDefault();
        // Buscador de módulos y acciones del header nuevo (sap-nav.js); si no está cargado, la paleta Ctrl+K de siempre.
        if (window.SAP_NAV && typeof window.SAP_NAV.open === 'function') { window.SAP_NAV.open(); return; }
        var fake = new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true });
        document.dispatchEvent(fake);
    });

    // Atrás (Alt+←) por defecto: si nadie lo atiende y hay data-sap-back, navega
    document.addEventListener('sap:action', function (e) {
        if (e.detail.id !== 'back') return;
        setTimeout(function () {
            if (e.defaultPrevented) return;
            var page = document.querySelector('[data-sap-back]');
            if (page) navigate(page.getAttribute('data-sap-back'));
            else if (history.length > 1) history.back();
        }, 0);
    });

    // Reloj de la barra de estado
    function tick() {
        var s = document.querySelector('[data-sap-status-time]');
        if (s && !s.textContent) s.textContent = hhmm();
    }

    function init() {
        evaluateActions();
        tick();
        var initial = document.querySelector('[data-sap-initial-status]');
        if (initial) SAP.status(initial.getAttribute('data-sap-initial-status'), initial.getAttribute('data-sap-initial-tone') || 'ok');
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
