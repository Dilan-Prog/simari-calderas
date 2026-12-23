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
    var openMenuBtn = null;
    function closeMenu() {
        if (openMenu) { openMenu.remove(); openMenu = null; }
        if (openMenuBtn) { openMenuBtn.setAttribute('aria-expanded', 'false'); openMenuBtn = null; }
    }
    function showMenu(btn) {
        closeMenu();
        var items = [];
        try { items = JSON.parse(btn.getAttribute('data-sap-menu') || '[]'); } catch (e) { items = []; }
        var ul = el('ul', { class: 'sap-menu', role: 'menu' });
        // Cada opción: [id, texto, atajo?, ícono-svg-path?, deshabilitada?] (como el menú del diseño).
        items.forEach(function (it) {
            var li = el('li');
            var mb = el('button', { type: 'button', role: 'menuitem', 'data-menu-id': it[0] });
            if (it[4]) mb.disabled = true;
            mb.innerHTML = (it[3] ? '<svg class="sap-btn__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + esc(it[3]) + '"/></svg>' : '')
                + '<span class="sap-menu__label">' + esc(it[1]) + '</span>'
                + (it[2] ? '<span class="sap-menu__keys">' + esc(it[2]) + '</span>' : '');
            mb.addEventListener('click', function () { closeMenu(); runAction(btn.getAttribute('data-sap-action'), it[0]); });
            li.appendChild(mb); ul.appendChild(li);
        });
        document.body.appendChild(ul);
        var r = btn.getBoundingClientRect();
        ul.style.left = (r.left + window.scrollX) + 'px';
        ul.style.top = (r.bottom + window.scrollY + 6) + 'px';
        ul.style.position = 'absolute';
        openMenu = ul;
        openMenuBtn = btn; btn.setAttribute('aria-expanded', 'true');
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
        if (openMenu && !(e.target.closest && e.target.closest('.sap-menu')) && !(openMenuBtn && openMenuBtn.contains(e.target))) closeMenu();
        if (!b || b.disabled) return;
        e.preventDefault();
        if (b.hasAttribute('data-sap-menu')) { if (openMenuBtn === b) { closeMenu(); return; } showMenu(b); return; }
        runAction(b.getAttribute('data-sap-action'));
    });

    // Tooltips con atajo
    var tip = null;
    document.addEventListener('mouseover', function (e) {
        var t = e.target.closest && e.target.closest('[data-sap-tip]');
        if (!t) return;
        if (!tip) { tip = el('div', { class: 'sap-tooltip', role: 'tooltip' }); document.body.appendChild(tip); }
        // Como en el diseño: «Texto (atajo)», debajo del botón y alineado a su izquierda.
        var sc = t.getAttribute('data-sap-shortcut');
        var keys = sc ? sc.split('/')[0].trim() : '';
        tip.textContent = t.getAttribute('data-sap-tip') + (keys ? ' (' + keys + ')' : '');
        tip.style.display = 'block';
        var r = t.getBoundingClientRect();
        tip.style.left = Math.max(4, Math.min(window.innerWidth - tip.offsetWidth - 4, r.left)) + 'px';
        tip.style.top = (r.bottom + 6) + 'px';
    });
    document.addEventListener('mouseout', function (e) {
        var t = e.target.closest && e.target.closest('[data-sap-tip]');
        if (t && tip) tip.style.display = 'none';
    });
    document.addEventListener('mousedown', function () { if (tip) tip.style.display = 'none'; }, true);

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
    // Íconos de la barra de estado del diseño (MD_I.ok / warn / bad / info).
    var STATUS_ICONS = {
        ok: 'M20 6 9 17l-5-5',
        warn: 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        bad: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        info: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01'
    };
    function statusEl() { return document.querySelector('[data-sap-statusbar]'); }
    var statusTimer = null;
    /** Ayuda fija de la barra de estado (p. ej. «Hoja (Excel) · clic en una celda…»); se muestra cuando no hay mensaje. */
    SAP.statusHint = function (hint) {
        var bar = statusEl();
        if (!bar) return;
        if (hint) bar.setAttribute('data-hint', hint); else bar.removeAttribute('data-hint');
        var txt = bar.querySelector('[data-sap-status-text]');
        if (txt && !txt.textContent) SAP.status('', 'info');
    };
    SAP.status = function (message, tone, opts) {
        opts = opts || {};
        var bar = statusEl();
        if (!bar) return;
        tone = tone || 'info';
        // Sin mensaje: vuelve a la ayuda fija de la pantalla (SAP.statusHint), como en el diseño.
        if (!message && bar.getAttribute('data-hint')) { message = bar.getAttribute('data-hint'); tone = 'info'; }
        bar.setAttribute('data-tone', tone);
        if (message) bar.removeAttribute('data-empty'); else bar.setAttribute('data-empty', '');
        var ic = bar.querySelector('[data-sap-status-icon]');
        if (ic) ic.setAttribute('d', STATUS_ICONS[tone] || STATUS_ICONS.info);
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
        // Celular: la barra de estado no se ve; el mensaje sale como aviso (salvo la ayuda fija o si ya hay un aviso igual).
        if (isPhone() && message && message !== bar.getAttribute('data-hint') && !opts.noToast && !toastShowing(message)) {
            SAP.toast(message, { tone: tone, timeout: tone === 'bad' ? 8000 : 4000, action: (opts.actions || [])[0] });
        }
    };

    /** Texto extra de la derecha de la barra de estado (p. ej. «Hoja · Variante «Estándar»»). */
    SAP.statusMeta = function (text) {
        var bar = statusEl();
        var x = bar && bar.querySelector('[data-sap-status-extra]');
        if (x) x.textContent = text ? ' · ' + text : '';
    };

    // ---------- avisos ----------
    function toastHost() {
        var h = document.querySelector('.sap-toasts');
        if (!h) { h = el('div', { class: 'sap-toasts', 'aria-live': 'polite' }); document.body.appendChild(h); }
        return h;
    }
    /**
     * SAP.toast(mensaje, {tone, title, action:{label,onClick}, timeout}) — tarjeta blanca del diseño
     * («Eliminado · Deshacer»): franja de color a la izquierda, título, texto y barra de tiempo.
     */
    SAP.toast = function (message, opts) {
        opts = opts || {};
        var tone = opts.tone || 'info';
        var ms = opts.timeout == null ? 8000 : opts.timeout;
        var t = el('div', { class: 'sap-toast', 'data-tone': tone, role: tone === 'bad' ? 'alert' : 'status' });
        t.appendChild(el('div', { class: 'sap-toast__bar', 'aria-hidden': 'true' }));
        var body = el('div', { class: 'sap-toast__body' });
        if (opts.title) body.appendChild(el('div', { class: 'sap-toast__title', text: opts.title }));
        body.appendChild(el('div', { class: 'sap-toast__text', text: message }));
        if (ms) {
            var track = el('div', { class: 'sap-toast__track', 'aria-hidden': 'true' });
            var fill = el('div', { class: 'sap-toast__fill' });
            fill.style.animation = 'sap-drain ' + ms + 'ms linear forwards';
            track.appendChild(fill); body.appendChild(track);
        }
        t.appendChild(body);
        if (opts.action) {
            var a = el('button', { type: 'button', class: 'sap-toast__action' });
            a.textContent = opts.action.label;
            a.addEventListener('click', function () { close(); opts.action.onClick && opts.action.onClick(); });
            t.appendChild(a);
        }
        if (!ms || !opts.action) {
            var x = el('button', { type: 'button', class: 'sap-toast__close', 'aria-label': 'Cerrar' }, '&times;');
            x.addEventListener('click', close);
            t.appendChild(x);
        }
        toastHost().appendChild(t);
        var timer = ms ? setTimeout(close, ms) : null;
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
     * onClick(handle) puede devolver false para dejar el diálogo abierto. beforeClose() → bool o Promise<bool>: con false,
     * la X, Esc y el clic fuera no cierran.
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
            var asking = false;
            function tryClose(reason) {
                if (!o.beforeClose) { close(reason); return; }
                if (asking) return; asking = true;
                Promise.resolve(o.beforeClose(reason)).then(function (ok) { asking = false; if (ok !== false) close(reason); }, function () { asking = false; });
            }
            x.addEventListener('click', function () { tryClose('x'); });
            back.addEventListener('mousedown', function (e) { if (e.target === back && o.closeOnBackdrop !== false) tryClose('backdrop'); });
            dlg.addEventListener('keydown', function (e) {
                if (dialogStack[dialogStack.length - 1] !== handle) return;
                if (e.key === 'Escape' && !e.defaultPrevented) { e.preventDefault(); e.stopPropagation(); tryClose('esc'); }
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
    var leaveText = null;
    SAP.dirty = {
        set: function (v) {
            dirty = !!v;
            document.querySelectorAll('[data-sap-dirty-pill]').forEach(function (p) { p.hidden = !dirty; });
            emit('sap:dirty', { dirty: dirty });
        },
        get: function () { return dirty; },
        onSave: function (fn) { saveHandler = fn; },
        /**
         * Pantalla con su propio aviso de salida (p. ej. Cotización Crear / Editar): fn() → {title, message} o null.
         * Con él, salir pregunta «Seguir editando» / «Salir sin guardar»; sin él, el «¿Desea guardar los cambios?» Sí / No / Cancelar.
         */
        onLeave: function (fn) { leaveText = fn; },
        /** Texto del aviso propio de salida de la pantalla, o null. */
        leaveText: function () { return leaveText ? leaveText() : null; },
        /** Corre el guardado registrado (onSave). Promise<bool>; sin manejador, true. */
        save: function () { return saveHandler ? Promise.resolve(saveHandler()) : Promise.resolve(true); }
    };
    window.addEventListener('beforeunload', function (e) {
        if (!dirty) return;
        e.preventDefault();
        e.returnValue = '';
    });

    /** «¿Desea guardar los cambios?» Sí / No / Cancelar → Promise<'yes'|'no'|'cancel'> (diálogo de la barra estándar del diseño) */
    SAP.confirmSave = function (title) {
        return new Promise(function (resolve) {
            var done = false;
            var box = el('div', { class: 'sap-ask' });
            box.appendChild(el('span', { class: 'sap-ask__icon', 'aria-hidden': 'true', text: '?' }));
            var txt = el('div', { class: 'sap-ask__txt' });
            txt.appendChild(el('b', { text: '¿Desea guardar los cambios?' }));
            txt.appendChild(el('span', { text: 'Tienes cambios sin guardar' + (title ? ' en «' + title + '»' : '') + '. «Sí» los guarda y continúa, «No» los descarta y continúa, «Cancelar» te deja aquí.' }));
            box.appendChild(txt);
            SAP.dialog.open({
                title: '¿Desea guardar los cambios?', content: box, layer: 'confirm', className: 'sap-dialog--ask', closeOnBackdrop: false,
                buttons: [
                    { id: 'yes', label: 'Sí', primary: true, onClick: function () { done = true; resolve('yes'); } },
                    { id: 'no', label: 'No', onClick: function () { done = true; resolve('no'); } },
                    { id: 'cancel', label: 'Cancelar', onClick: function () { done = true; resolve('cancel'); } }
                ],
                onClose: function () { if (!done) resolve('cancel'); }
            });
        });
    };

    /** «Tienes cambios sin guardar» Seguir editando (foco) / Salir sin guardar (rojo) → Promise<bool salir> */
    SAP.confirmLeave = function (o) {
        o = o || {};
        return new Promise(function (resolve) {
            var done = false;
            var box = el('div', { class: 'sap-ask' });
            box.appendChild(el('span', { class: 'sap-ask__icon', 'aria-hidden': 'true', text: '!' }));
            var txt = el('div', { class: 'sap-ask__txt' });
            txt.appendChild(el('b', { text: o.title || 'Tienes cambios sin guardar' }));
            txt.appendChild(el('span', { text: o.message || 'Si sales ahora se pierden los cambios. Guárdalos antes o sigue editando.' }));
            box.appendChild(txt);
            var h = SAP.dialog.open({
                title: o.title || 'Tienes cambios sin guardar', content: box, layer: 'confirm', className: 'sap-dialog--ask', closeOnBackdrop: false,
                buttons: [
                    { id: 'stay', label: 'Seguir editando', onClick: function () { done = true; resolve(false); } },
                    { id: 'leave', label: 'Salir sin guardar', primary: true, danger: true, onClick: function () { done = true; resolve(true); } }
                ],
                onClose: function () { if (!done) resolve(false); }
            });
            try { h.buttons.stay.focus(); } catch (e) {}
        });
    };

    /** Navega respetando cambios sin guardar (modal propio, nunca el aviso nativo del navegador). */
    function navigate(url, opts) {
        var reload = !!(opts && opts.reload);
        var go0 = function () { if (reload) window.location.reload(); else window.location.assign(url); };
        if (!dirty) { go0(); return; }
        var custom = leaveText ? leaveText() : null;
        if (custom) {
            SAP.confirmLeave(custom).then(function (go) { if (go) { SAP.dirty.set(false); go0(); } });
            return;
        }
        var title = (document.querySelector('[data-sap-title]') || {}).textContent || '';
        SAP.confirmSave(title.trim()).then(function (ans) {
            if (ans === 'cancel') return;
            if (ans === 'no') { SAP.dirty.set(false); go0(); return; }
            if (!saveHandler) { SAP.dirty.set(false); go0(); return; }
            Promise.resolve(saveHandler()).then(function (ok) {
                if (ok) { SAP.dirty.set(false); go0(); }
                else SAP.status('No se guardó: corrige los campos marcados antes de salir', 'bad');
            });
        });
    }
    SAP.navigate = navigate;

    // Recargar con F5 / Ctrl+R (Cmd+R, Ctrl+Shift+R, Ctrl+F5) con cambios sin guardar: en lugar del aviso del
    // navegador sale el diálogo propio «¿Desea guardar los cambios?». El botón ⟳ del navegador y cerrar la
    // pestaña no se pueden interceptar: ahí sigue el aviso nativo (beforeunload).
    document.addEventListener('keydown', function (e) {
        if (!dirty) return;
        var k = (e.key || '').toLowerCase();
        var isReload = k === 'f5' || ((e.ctrlKey || e.metaKey) && k === 'r');
        if (!isReload) return;
        e.preventDefault(); e.stopPropagation();
        if (document.querySelector('.sap-backdrop--confirm')) return;
        navigate(window.location.href, { reload: true });
    }, true);

    // Con cambios sin guardar, cualquier enlace que saca de la pantalla (logo/Inicio, Directorios, perfil, ruta,
    // enlaces del contenido) pasa por el modal de la app. Se escucha en burbuja y se respeta e.defaultPrevented:
    // los enlaces que la propia pantalla atiende con JS (pestañas, ayudas F4) no se interceptan.
    // beforeunload (arriba) queda solo para cerrar la pestaña, recargar o el «atrás» del navegador.
    SAP.isLeavingLink = function (a, e) {
        if (!a || !a.href || (e && (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0))) return false;
        if (a.hasAttribute('download') || a.hasAttribute('data-sap-nav-skip')) return false;
        var t = (a.getAttribute('target') || '').toLowerCase();
        if (t && t !== '_self') return false;
        var raw = a.getAttribute('href') || '';
        if (!raw || raw.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(raw)) return false;
        if (a.origin && a.origin !== window.location.origin) return false;
        // Mismo documento con otro #ancla: no sale de la pantalla.
        if (a.pathname === window.location.pathname && a.search === window.location.search && a.hash) return false;
        return true;
    };
    document.addEventListener('click', function (e) {
        if (!dirty) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!SAP.isLeavingLink(a, e)) return;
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

    // Directorios › Eliminar → «elige el registro» abre la ficha con ?accion=eliminar: se lanza el «Eliminar»
    // de la propia pantalla (sus revisiones de dependencias) y se quita el parámetro de la URL.
    (function () {
        var m = /[?&]accion=eliminar(?:&|$)/.test(location.search);
        if (!m) return;
        try {
            var u = new URL(location.href);
            u.searchParams.delete('accion');
            history.replaceState(history.state, '', u.pathname + (u.search || '') + u.hash);
        } catch (e) {}
        function fire() {
            var b = document.querySelector('[data-sap-action="delete"]');
            if (!b) { SAP.status && SAP.status('Esta pantalla no tiene «Eliminar».', 'warn'); return; }
            if (b.disabled) { SAP.status && SAP.status(b.getAttribute('title') || 'Este registro no se puede eliminar.', 'warn'); return; }
            runAction('delete');
        }
        // Después de que los scripts de la pantalla registraron su «Eliminar».
        window.addEventListener('load', function () { setTimeout(fire, 150); });
    })();

    // Reloj de la barra de estado
    function tick() {
        var s = document.querySelector('[data-sap-status-time]');
        if (s && !s.textContent) s.textContent = hhmm();
    }

    // ---------- celular: barra de acciones con «Más» ----------
    // A 640 px o menos solo quedan a la vista Crear, Editar, Buscar y Guardar (CSS); todo lo demás de la barra
    // (por su data-sap-action, sin tocar cada módulo) se ofrece en el menú «Más», incluidos los submenús.
    var phoneMq = window.matchMedia ? window.matchMedia('(max-width: 640px)') : null;
    function isPhone() { return !!(phoneMq && phoneMq.matches); }
    function toastShowing(msg) {
        return Array.prototype.some.call(document.querySelectorAll('.sap-toasts .sap-toast__text'), function (n) { return n.textContent === msg; });
    }
    function hiddenOnPhone(b) { return b.offsetParent === null || getComputedStyle(b).display === 'none'; }
    function moreItems(bar) {
        var out = [];
        Array.prototype.forEach.call(bar.querySelectorAll('[data-sap-action]'), function (b) {
            if (b.closest('[hidden]') || !hiddenOnPhone(b)) return;   // lo que el módulo oculta a propósito no va al menú
            var label = b.getAttribute('aria-label') || b.textContent.trim();
            var sub = [];
            try { sub = JSON.parse(b.getAttribute('data-sap-menu') || '[]'); } catch (e) { sub = []; }
            if (sub.length) {
                sub.forEach(function (it) {
                    out.push({ label: (b.getAttribute('data-sap-action') === 'more' ? '' : label + ' · ') + it[1], disabled: b.disabled || !!it[4], run: function () { runAction(b.getAttribute('data-sap-action'), it[0]); } });
                });
            } else {
                out.push({ label: label, disabled: b.disabled, run: function () { b.click(); } });
            }
        });
        return out;
    }
    function showMoreMenu(btn, bar) {
        closeMenu();
        var ul = el('ul', { class: 'sap-menu sap-menu--more', role: 'menu', 'aria-label': 'Más acciones' });
        var items = moreItems(bar);
        if (!items.length) ul.appendChild(el('li', { class: 'sap-menu__empty', text: 'No hay más acciones' }));
        items.forEach(function (it) {
            var li = el('li');
            var mb = el('button', { type: 'button', role: 'menuitem' }, '<span class="sap-menu__label">' + esc(it.label) + '</span>');
            if (it.disabled) mb.disabled = true;
            mb.addEventListener('click', function () { closeMenu(); it.run(); });
            li.appendChild(mb); ul.appendChild(li);
        });
        document.body.appendChild(ul);
        var r = btn.getBoundingClientRect();
        ul.style.position = 'absolute';
        ul.style.top = (r.bottom + window.scrollY + 6) + 'px';
        ul.style.left = Math.max(8, Math.min(window.innerWidth - ul.offsetWidth - 8, r.right - ul.offsetWidth)) + window.scrollX + 'px';
        openMenu = ul; openMenuBtn = btn; btn.setAttribute('aria-expanded', 'true');
        var first = ul.querySelector('button:not(:disabled)'); if (first) first.focus();
        ul.addEventListener('keydown', function (e) {
            var bs = Array.prototype.slice.call(ul.querySelectorAll('button:not(:disabled)'));
            var i = bs.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') { e.preventDefault(); (bs[i + 1] || bs[0]).focus(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); (bs[i - 1] || bs[bs.length - 1]).focus(); }
            else if (e.key === 'Escape') { closeMenu(); btn.focus(); }
        });
    }
    function mountMore() {
        Array.prototype.forEach.call(document.querySelectorAll('.sap-actionbar__buttons'), function (bar) {
            if (bar.querySelector('.sap-more')) return;
            var btn = el('button', { type: 'button', class: 'sap-btn sap-more', 'aria-haspopup': 'menu', 'aria-expanded': 'false', 'aria-label': 'Más acciones' },
                '<svg class="sap-btn__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg><span class="sap-btn__label">Más</span>');
            btn.addEventListener('click', function () { if (openMenuBtn === btn) { closeMenu(); return; } showMoreMenu(btn, bar); });
            bar.appendChild(btn);
        });
    }
    if (phoneMq && phoneMq.addEventListener) phoneMq.addEventListener('change', function () { if (openMenuBtn && openMenuBtn.classList.contains('sap-more')) closeMenu(); });

    function init() {
        mountMore();
        evaluateActions();
        tick();
        var initial = document.querySelector('[data-sap-initial-status]');
        if (initial) SAP.status(initial.getAttribute('data-sap-initial-status'), initial.getAttribute('data-sap-initial-tone') || 'ok');
        else {
            var sb = statusEl();
            var st = sb && sb.querySelector('[data-sap-status-text]');
            if (sb && st && !st.textContent) sb.setAttribute('data-empty', '');
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
