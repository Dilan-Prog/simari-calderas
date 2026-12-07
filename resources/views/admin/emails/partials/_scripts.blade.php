{{-- Gestión de correos (bandeja): navegación sin recargar, acciones, selección en lote, lector y vivo.
     JS en línea a propósito (sin build). Se apoya en window.eqToast del layout para los avisos. --}}
<script>
(function () {
    'use strict';
    var shell = document.querySelector('[data-mx]');
    if (!shell) return;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var loading = null;

    function toast(ok, body) {
        if (window.eqToast) window.eqToast({ type: ok ? 'ok' : 'err', title: ok ? 'Listo' : 'No se pudo completar', body: body, seconds: ok ? 3 : 6 });
        else if (!ok && window.eqAlert) window.eqAlert({ title: 'No se pudo completar', message: body, tone: 'danger' });
    }
    function pane(name, root) { return (root || document).querySelector('[data-mx-pane="' + name + '"]'); }

    // ── Navegación: se pide la misma URL y se reemplazan los paneles (Atrás/Adelante y recargar siguen funcionando) ──
    function load(url, opts) {
        opts = opts || {};
        if (loading) loading.abort();
        var ctrl = loading = new AbortController();
        var rows = shell.querySelector('[data-mx-rows]');
        var keepScroll = opts.keepScroll ? (rows ? rows.scrollTop : 0) : null;
        var readerScroll = opts.keepScroll ? (shell.querySelector('.mx-reader-scroll') || {}).scrollTop : null;
        shell.setAttribute('aria-busy', 'true');
        return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, signal: ctrl.signal, credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok || r.redirected && r.url.indexOf('/correos') === -1) throw new Error('nav');
                return r.text();
            })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var next = doc.querySelector('[data-mx]');
                if (!next) throw new Error('nav');
                (opts.panes || ['folders', 'list', 'reader']).forEach(function (p) {
                    var a = pane(p), b = pane(p, doc);
                    if (a && b) a.innerHTML = b.innerHTML;
                });
                if (!opts.panes || opts.panes.indexOf('reader') !== -1) {
                    shell.classList.toggle('has-thread', next.classList.contains('has-thread'));
                }
                ['data-mx-fp', 'data-mx-ctx-folder'].forEach(function (a) { shell.setAttribute(a, next.getAttribute(a) || ''); });
                // La búsqueda de arriba sigue la carpeta actual.
                var sa = shell.querySelector('[data-mx-search]'), sb = doc.querySelector('[data-mx-search]');
                if (sa && sb && document.activeElement !== sa.querySelector('input[name=q]')) sa.innerHTML = sb.innerHTML;
                if (opts.push) history.pushState({ mx: 1 }, '', url);
                else if (opts.replace) history.replaceState({ mx: 1 }, '', url);
                var r2 = shell.querySelector('[data-mx-rows]');
                if (keepScroll !== null && r2) r2.scrollTop = keepScroll;
                var rs = shell.querySelector('.mx-reader-scroll');
                if (readerScroll && rs) rs.scrollTop = readerScroll;
                shell.classList.remove('show-folders');
                document.title = doc.title || document.title;
                initReader();
                updateSel();
            })
            .catch(function (e) { if (e.name !== 'AbortError') location.href = url; })
            .finally(function () { if (loading === ctrl) loading = null; shell.removeAttribute('aria-busy'); });
    }
    function refresh(panes) { return load(location.href, { keepScroll: true, panes: panes }); }

    shell.addEventListener('click', function (e) {
        var a = e.target.closest('a[data-mx-nav]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        e.preventDefault();
        if (a.hasAttribute('data-mx-open')) {
            var row = a.closest('.mx-row');
            shell.querySelectorAll('.mx-row.is-active').forEach(function (r) { r.classList.remove('is-active'); });
            if (row) { row.classList.add('is-active'); row.classList.remove('is-unread'); }
        }
        load(a.href, { push: true, keepScroll: a.hasAttribute('data-mx-open') });
    });
    shell.addEventListener('change', function (e) {
        var s = e.target.closest('select[data-mx-nav-select]');
        if (s) load(s.value, { push: true });
    });
    shell.addEventListener('submit', function (e) {
        var f = e.target.closest('form[data-mx-search]');
        if (!f) return;
        e.preventDefault();
        var url = new URL(f.action, location.href);
        new FormData(f).forEach(function (v, k) { if (v !== '') url.searchParams.set(k, v); });
        load(url.toString(), { push: true });
    });
    shell.addEventListener('change', function (e) {
        if (e.target.matches('[data-mx-search] input[name=all]') && e.target.form.q.value.trim() !== '') e.target.form.requestSubmit();
    });
    window.addEventListener('popstate', function () { load(location.href, {}); });

    // Cajón de carpetas (tableta / teléfono)
    shell.addEventListener('click', function (e) {
        if (e.target.closest('[data-mx-folders-toggle]')) shell.classList.toggle('show-folders');
    });

    // Menús <details>: se cierra el abierto al hacer clic fuera o al abrir otro.
    document.addEventListener('click', function (e) {
        document.querySelectorAll('.mx-shell details.mx-dd[open]').forEach(function (d) {
            if (!d.contains(e.target)) d.open = false;
        });
    });

    // ── Envío de acciones ──
    function post(url, data, method) {
        var body = new FormData();
        Object.keys(data || {}).forEach(function (k) {
            var v = data[k];
            if (Array.isArray(v)) v.forEach(function (x) { body.append(k + '[]', x); });
            else if (v !== null && v !== undefined) body.append(k, v);
        });
        return fetch(url, { method: method || 'POST', body: body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok || j.ok === false) {
                        var msg = j.message || 'Error ' + r.status;
                        if (j.errors) { var k = Object.keys(j.errors)[0]; if (k) msg = j.errors[k][0]; }
                        if (r.status === 403) msg = j.message || 'No tienes permiso para esta acción.';
                        throw new Error(msg);
                    }
                    return j;
                });
            });
    }
    // Ventana de confirmación del panel (window.eqConfirm); si no existe, se continúa.
    function ask(opts) { return window.eqConfirm ? window.eqConfirm(opts) : Promise.resolve(true); }

    function act(action, ids, extra, confirmText) {
        if (!ids.length) return;
        if (confirmText) {
            var danger = ['destroy', 'trash', 'spam'].indexOf(action) !== -1;
            return ask({ title: danger ? '¿Seguro?' : 'Confirmar', message: confirmText, tone: danger ? 'danger' : 'primary', confirmText: danger ? 'Sí, continuar' : 'Aceptar' })
                .then(function (ok) { return ok ? act(action, ids, extra, null) : undefined; });
        }
        var data = Object.assign({ ids: ids, action: action, ctx_folder: shell.getAttribute('data-mx-ctx-folder') || '' }, extra || {});
        var url = action === 'destroy' ? shell.getAttribute('data-mx-destroy') : shell.getAttribute('data-mx-bulk');
        return post(url, data).then(function (j) {
            toast(true, j.message || 'Listo.');
            var openId = (shell.querySelector('[data-mx-thread]') || {}).getAttribute && shell.querySelector('[data-mx-thread]').getAttribute('data-mx-thread');
            // Si la conversación abierta salió de la carpeta, se cierra el lector.
            if (openId && ids.indexOf(openId) !== -1 && ['move', 'trash', 'restore', 'destroy', 'spam', 'archive'].indexOf(action) !== -1) {
                var u = new URL(location.href); u.searchParams.delete('thread');
                return load(u.toString(), { replace: true, keepScroll: true });
            }
            return refresh();
        }).catch(function (err) { toast(false, err.message); });
    }

    // Selección en lote
    function selected() { return Array.prototype.map.call(shell.querySelectorAll('[data-mx-check]:checked'), function (c) { return c.value; }); }
    function updateSel() {
        var list = pane('list'); if (!list) return;
        var ids = selected();
        list.classList.toggle('has-sel', ids.length > 0);
        var n = list.querySelector('[data-mx-seln]');
        if (n) n.textContent = ids.length === 1 ? '1 seleccionada' : ids.length + ' seleccionadas';
        shell.querySelectorAll('.mx-row').forEach(function (r) { var c = r.querySelector('[data-mx-check]'); r.classList.toggle('is-sel', !!(c && c.checked)); });
        var all = list.querySelector('[data-mx-selall]'), boxes = list.querySelectorAll('[data-mx-check]');
        if (all) { all.checked = boxes.length > 0 && ids.length === boxes.length; all.indeterminate = ids.length > 0 && ids.length < boxes.length; }
    }
    shell.addEventListener('change', function (e) {
        if (e.target.matches('[data-mx-check]')) updateSel();
        if (e.target.matches('[data-mx-selall]')) {
            shell.querySelectorAll('[data-mx-check]').forEach(function (c) { c.checked = e.target.checked; });
            updateSel();
        }
    });
    shell.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mx-act]');
        if (b) {
            e.preventDefault();
            var a = b.getAttribute('data-mx-act');
            act(a, selected(), { folder_id: b.getAttribute('data-folder'), label_id: b.getAttribute('data-label'), category: b.getAttribute('data-category') }, b.getAttribute('data-mx-confirm'));
            var d = b.closest('details'); if (d) d.open = false;
            return;
        }
        var one = e.target.closest('[data-mx-one]');
        if (one) {
            e.preventDefault();
            var tid = shell.querySelector('[data-mx-thread]').getAttribute('data-mx-thread');
            var a1 = one.getAttribute('data-mx-one');
            var p = act(a1, [tid], { folder_id: one.getAttribute('data-folder') }, one.getAttribute('data-mx-confirm'));
            // «No leído» deja de mostrar la conversación (si no, al recargar se marcaría leída otra vez).
            if (a1 === 'unread' && p) p.then(function () { var u = new URL(location.href); u.searchParams.delete('thread'); load(u.toString(), { replace: true, keepScroll: true }); });
            var d1 = one.closest('details'); if (d1) d1.open = false;
            return;
        }
        var star = e.target.closest('[data-mx-star]');
        if (star) {
            e.preventDefault();
            var on = star.classList.toggle('is-on');
            post(shell.getAttribute('data-mx-bulk'), { ids: [star.getAttribute('data-mx-star')], action: on ? 'star' : 'unstar' })
                .then(function () { refresh(['folders', 'list']); })
                .catch(function (err) { star.classList.toggle('is-on'); toast(false, err.message); });
            return;
        }
        var empty = e.target.closest('[data-mx-empty-folder]');
        if (empty) {
            ask({ title: 'Vaciar carpeta', message: empty.getAttribute('data-mx-confirm'), tone: 'danger', confirmText: 'Vaciar' }).then(function (ok) {
                if (!ok) return;
                post(empty.getAttribute('data-mx-empty-folder'), {}).then(function (j) { toast(true, j.message); refresh(); }).catch(function (err) { toast(false, err.message); });
            });
            return;
        }
        if (e.target.closest('[data-mx-refresh]')) { refresh(['folders', 'list']); return; }
        if (e.target.closest('[data-mx-sync-btn]')) { sync(e.target.closest('[data-mx-sync-btn]')); }
    });

    // ── Lector ──
    function fitFrame(f) {
        try {
            var d = f.contentDocument; if (!d || !d.documentElement) return;
            var h = Math.max(d.documentElement.scrollHeight, d.body ? d.body.scrollHeight : 0);
            f.style.height = Math.min(Math.max(h + 4, 60), 20000) + 'px';
            if (!f._mxObs && window.ResizeObserver && d.body) {
                f._mxObs = new ResizeObserver(function () { fitFrame(f); });
                f._mxObs.observe(d.body);
            }
        } catch (e) { f.style.height = '480px'; }
    }
    function initReader() {
        shell.querySelectorAll('iframe.mx-body').forEach(function (f) {
            if (f._mxInit) return; f._mxInit = true;
            f.addEventListener('load', function () { fitFrame(f); setTimeout(function () { fitFrame(f); }, 400); });
            if (f.getAttribute('src')) { try { if (f.contentDocument && f.contentDocument.readyState === 'complete') fitFrame(f); } catch (e) {} }
        });
    }
    shell.addEventListener('click', function (e) {
        var t = e.target.closest('[data-mx-toggle]');
        if (t) {
            var art = t.closest('.mx-msg');
            var open = art.classList.toggle('is-open');
            t.setAttribute('aria-expanded', open ? 'true' : 'false');
            var f = art.querySelector('iframe.mx-body');
            if (open && f && !f.getAttribute('src')) f.setAttribute('src', f.getAttribute('data-src'));
            return;
        }
        var img = e.target.closest('[data-mx-show-images]');
        if (img) {
            var a2 = img.closest('.mx-msg'), fr = a2.querySelector('iframe.mx-body');
            var u = new URL(fr.getAttribute('data-src'), location.href); u.searchParams.set('images', '1');
            fr._mxObs = null; fr.setAttribute('src', u.toString());
            img.closest('[data-mx-imgs]').remove();
            return;
        }
        var unlink = e.target.closest('[data-mx-unlink]');
        if (unlink) {
            var lk = shell.querySelector('[data-mx-linker]');
            post(lk.getAttribute('data-url'), { type: unlink.getAttribute('data-mx-unlink'), id: '' }).then(function (j) { toast(true, j.message); refresh(); }).catch(function (err) { toast(false, err.message); });
            return;
        }
        var q = e.target.closest('[data-mx-quick]');
        if (q) {
            ask({ title: 'Crear lead', message: 'Se creará un lead con ' + q.getAttribute('data-email') + ' y los correos de esta conversación, y aparecerá en Inbox de correo.', confirmText: 'Crear lead' }).then(function (ok) {
                if (!ok) return;
                post(q.getAttribute('data-mx-quick'), { email: q.getAttribute('data-email'), name: q.getAttribute('data-name') })
                    .then(function (j) {
                        refresh();
                        if (!j.lead_url) { toast(true, j.message); return; }
                        ask({ title: 'Lead creado', message: j.message + '\n\n¿Quieres abrirlo en la Bandeja de leads?', tone: 'info', confirmText: 'Abrir lead', cancelText: 'Quedarme aquí' })
                            .then(function (go) { if (go) window.location.href = j.lead_url; else toast(true, j.message); });
                    }).catch(function (err) { toast(false, err.message); });
            });
        }
    });
    shell.addEventListener('change', function (e) {
        var s = e.target.closest('select[data-mx-post]');
        if (s) {
            var d = {}; d[s.getAttribute('data-mx-name')] = s.value;
            post(s.getAttribute('data-mx-post'), d).then(function (j) { toast(true, j.message); refresh(['folders', 'list']); }).catch(function (err) { toast(false, err.message); });
            return;
        }
        if (e.target.matches('[data-mx-label]')) {
            var box = e.target.closest('[data-mx-labels]');
            var ids = Array.prototype.map.call(box.querySelectorAll('[data-mx-label]:checked'), function (c) { return c.value; });
            post(box.getAttribute('data-mx-labels'), ids.length ? { label_ids: ids } : { 'label_ids': '' })
                .then(function () { refresh(); }).catch(function (err) { toast(false, err.message); });
        }
    });
    shell.addEventListener('submit', function (e) {
        var f = e.target.closest('form[data-mx-quickform]');
        if (!f) return;
        e.preventDefault();
        var d = {}; new FormData(f).forEach(function (v, k) { d[k] = v; });
        post(f.getAttribute('data-mx-quickform'), d).then(function (j) { toast(true, j.message); refresh(); }).catch(function (err) { toast(false, err.message); });
    });

    // Ligar a cliente / proveedor / lead (buscador con sugerencias agrupadas)
    var linkTimer = null;
    shell.addEventListener('input', function (e) {
        var inp = e.target.closest('[data-mx-linker] input');
        if (!inp) return;
        var box = inp.closest('[data-mx-linker]');
        clearTimeout(linkTimer);
        linkTimer = setTimeout(function () {
            var q = inp.value.trim();
            var old = box.querySelector('.mx-sugg'); if (old) old.remove();
            if (q.length < 2) return;
            fetch(shell.getAttribute('data-mx-contacts') + '?types=cliente,proveedor,lead&q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    var old2 = box.querySelector('.mx-sugg'); if (old2) old2.remove();
                    var list = document.createElement('div'); list.className = 'mx-sugg';
                    if (!j.groups || !j.groups.length) { list.innerHTML = '<div class="mx-sugg-h">Sin resultados</div>'; }
                    (j.groups || []).forEach(function (g) {
                        var h = document.createElement('div'); h.className = 'mx-sugg-h'; h.textContent = g.label; list.appendChild(h);
                        g.items.forEach(function (it) {
                            if (!it.id) return;
                            var b = document.createElement('button'); b.type = 'button';
                            var bn = document.createElement('b'); bn.textContent = it.name || it.email;
                            var sm = document.createElement('small'); sm.textContent = [it.company, it.email].filter(Boolean).join(' · ');
                            b.appendChild(bn); b.appendChild(sm);
                            b.addEventListener('click', function () {
                                post(box.getAttribute('data-url'), { type: it.type, id: it.id }).then(function (r) { toast(true, r.message); refresh(); }).catch(function (err) { toast(false, err.message); });
                            });
                            list.appendChild(b);
                        });
                    });
                    box.appendChild(list);
                });
        }, 220);
    });

    // ── Sincronizar y vivo ──
    function sync(btn) {
        btn.disabled = true; var txt = btn.textContent; btn.textContent = 'Sincronizando…';
        post(shell.getAttribute('data-mx-sync'), {})
            .then(function (j) { toast(true, j.message || 'Listo.'); return refresh(['folders', 'list']); })
            .catch(function (err) { toast(false, err.message); })
            .finally(function () { var b = shell.querySelector('[data-mx-sync-btn]'); if (b) { b.disabled = false; b.textContent = txt; } });
    }
    function poll() {
        if (document.hidden || loading) return;
        fetch(shell.getAttribute('data-mx-live'), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                if (!j || !j.fp) return;
                var imp = shell.querySelector('[data-mx-imported]');
                if (imp && j.imported !== null && j.imported !== undefined) imp.textContent = Number(j.imported).toLocaleString('es-MX');
                var syn = shell.querySelector('[data-mx-synced]'); if (syn && j.synced) syn.textContent = 'Última sincronización ' + j.synced;
                if (j.fp !== shell.getAttribute('data-mx-fp') && !selected().length && !shell.querySelector('details.mx-dd[open]')) {
                    refresh(['folders', 'list']);
                }
            }).catch(function () {});
    }
    setInterval(poll, 30000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });

    history.replaceState({ mx: 1 }, '', location.href);
    initReader();
    updateSel();
})();
</script>
