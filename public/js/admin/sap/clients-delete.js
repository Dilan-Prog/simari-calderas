/*
 * Clientes v2 — Diálogo Eliminar (diseño §7: M.eliminar = {modo:'definitivo', alternativa, confirmarCon:'rfc'}).
 * window.ClientsDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], inactivated: [ids]}
 * Pide al servidor «Dónde se usa» (bloqueos y avisos), ofrece «Cambiar el estado a Inactivo…» (Recomendado,
 * preseleccionada con dependencias, con Deshacer ~6 s) o «Eliminar definitivamente» (con un registro pide el RFC).
 * Con varios registros: pestañas «Un registro / En lote (n)».
 */
(function () {
    'use strict';
    if (window.ClientsDelete) return;
    var SAP = window.SAP = window.SAP || {};

    var ALT = 'Cambiar el estado a Inactivo (no borra nada y se puede revertir)';
    var ALT_BTN = 'Cambiar a Inactivo';   // botón corto: el pie (ayuda + Cancelar + acción) cabe en una línea
    var ALT_DESC = 'Conserva el registro, sus documentos y su historial. Se revierte cuando quieras.';
    var VERB = 'Eliminar definitivamente';
    var DEL_DESC = 'No se puede deshacer. El historial conserva solo el registro de que existió.';
    var TONES = {
        ok: ['#15803d', '#e6f4ea', '#16a34a'], bad: ['#b91c1c', '#fde8e8', '#dc2626'], warn: ['#a16207', '#fef3c7', '#f59e0b'],
        info: ['#1d4ed8', '#e8effd', '#2563eb'], neu: ['#4b5563', '#f0f1f3', '#9ca3af'], brand: ['#c2410c', '#ffedd5', '#f97316']
    };
    var IC = {
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        x: 'M18 6 6 18M6 6l12 12',
        doc: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        bad: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        warn: 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z'
    };
    function svg(d, w, sw) {
        return '<svg width="' + w + '" height="' + w + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function say(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone || 'info', opts); }
    function csrf() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    function fetchJson(url, opts) {
        if (SAP.fetchJson) return SAP.fetchJson(url, opts);
        opts = opts || {};
        return fetch(url, { method: opts.method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: opts.body ? JSON.stringify(opts.body) : undefined })
            .then(function (r) { return r.text().then(function (t) { var d = null; try { d = t ? JSON.parse(t) : null; } catch (e) { d = { message: t }; } return { ok: r.ok, status: r.status, data: d }; }); });
    }
    function conf() {
        var el = document.querySelector('[data-clients-delete]');
        var g = function (k, def) { return el ? el.getAttribute(k) : def; };
        return {
            deps: g('data-url-deps', '/admin/clientes-v2/eliminar/dependencias'),
            inactivate: g('data-url-inactivate', '/admin/clientes-v2/eliminar/inactivar'),
            reactivate: g('data-url-reactivate', '/admin/clientes-v2/eliminar/reactivar'),
            destroy: g('data-url-destroy', '/admin/clientes-v2/eliminar'),
            canEdit: g('data-can-edit', '1') === '1',
            canDelete: g('data-can-delete', '1') === '1'
        };
    }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

    function open(o) {
        o = o || {};
        var ids = (o.ids || []).map(Number).filter(Boolean);
        if (!ids.length) return;
        var C = conf();
        var st = { items: [], loading: true, lote: ids.length > 1, opt: '', typed: '', deact: {}, busy: false };
        var prev = document.activeElement;

        var back = document.createElement('div');
        back.className = 'cd-back';
        back.innerHTML = '<section class="cd" role="alertdialog" aria-modal="true" aria-labelledby="cd-t">' +
            '<div class="cd-head"><span class="cd-head__ic">' + svg(IC.trash, 18) + '</span>' +
            '<div class="cd-head__t"><h2 id="cd-t" data-cd-title>Eliminar</h2><span data-cd-sub>Antes de confirmar, el sistema revisó dónde se usa.</span></div>' +
            '<div class="cd-tabs" role="tablist" aria-label="Caso" data-cd-tabs hidden></div>' +
            '<button type="button" class="cd-x" data-cd-close aria-label="Cerrar sin eliminar">' + svg(IC.x, 18) + '</button></div>' +
            '<div class="cd-body" data-cd-body><div class="cd-loading">Revisando dónde se usa…</div></div>' +
            '<div class="cd-foot"><span class="cd-foot__t" data-cd-foot></span>' +
            '<button type="button" class="cd-cancel" data-cd-close>Cancelar</button>' +
            '<button type="button" class="cd-ok-btn" data-cd-ok disabled>' + VERB + '</button></div></section>';
        document.body.appendChild(back);
        var $ = function (s) { return back.querySelector(s); };

        function close(silent) {
            back.remove();
            document.removeEventListener('keydown', onKey, true);
            if (!silent) say('No se eliminó nada', 'info');
            if (prev && prev.focus) prev.focus();
        }
        function onKey(e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); return; }
            if (e.key === 'Enter' && !e.shiftKey && !(e.target.tagName === 'BUTTON' || e.target.tagName === 'A')) {
                e.preventDefault(); e.stopPropagation();
                var ok = $('[data-cd-ok]'); if (!ok.disabled) confirm();
                return;
            }
            if (e.key === 'Tab') {
                var f = Array.prototype.slice.call(back.querySelectorAll('button:not([disabled]),input,a[href]')).filter(function (x) { return x.offsetParent !== null; });
                if (!f.length) return;
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
            }
        }
        document.addEventListener('keydown', onKey, true);
        back.addEventListener('mousedown', function (e) { if (e.target === back) close(); });

        function one() { return st.items[0] || null; }
        function hasDeps(it) { return it && (it.blockers.length + it.warnings.length) > 0; }
        function canAlt() { return C.canEdit; }
        function curOpt() {
            if (st.opt) return st.opt;
            var it = one();
            return canAlt() && (hasDeps(it) || !C.canDelete || (it && !it.can_delete)) ? 'alt' : 'del';
        }
        function delDisabled(it) { return !C.canDelete || !it || !it.can_delete; }

        function render() {
            if (st.loading) return;
            var it = one();
            var tabs = $('[data-cd-tabs]');
            tabs.hidden = ids.length < 2;
            if (ids.length > 1) {
                tabs.innerHTML = [['one', 'Un registro', !st.lote], ['lote', 'En lote (' + st.items.length + ')', st.lote]].map(function (t) {
                    return '<button type="button" role="tab" class="cd-tab" data-cd-tab="' + t[0] + '" aria-selected="' + (t[2] ? 'true' : 'false') + '">' + esc(t[1]) + '</button>';
                }).join('');
            }
            var ok = $('[data-cd-ok]');
            if (st.lote) { renderLote(ok); return; }

            var opt = curOpt();
            var tone = TONES[it.status[1]] || TONES.neu;
            var nB = it.blockers.length, nW = it.warnings.length;
            $('[data-cd-title]').textContent = '¿' + VERB + ' «' + it.label + '»?';
            $('[data-cd-sub]').textContent = 'Antes de confirmar, el sistema revisó dónde se usa.';
            var deps = it.blockers.map(function (b) { return { t: b.label, block: true, url: b.url, effect: 'Impide eliminar definitivamente hasta resolverlo.' }; })
                .concat(it.warnings.map(function (w) { return { t: w.label, block: false, url: w.url, effect: w.effect_text }; }));
            var why = nB ? 'No se puede eliminar definitivamente: ' + it.blockers.map(function (b) { return b.label; }).join(' · ') + '. Resuélvelo primero' + (canAlt() ? ' o usa «' + ALT + '».' : '.') : (!C.canDelete ? 'Tu rol no puede eliminar clientes.' : '');
            var needType = opt === 'del' && !delDisabled(it);
            var match = st.typed.trim() === it.confirm;
            var html =
                '<div class="cd-rec"><span class="cd-rec__ic">' + svg(IC.doc, 20, 1.6) + '</span><div class="cd-rec__t">' +
                '<div class="cd-rec__n"><b>' + esc(it.label) + '</b><span class="cd-pill" style="color:' + tone[0] + ';background:' + tone[1] + '"><span class="cd-pill__dot" style="background:' + tone[2] + '"></span>' + esc(it.status[0]) + '</span></div>' +
                '<span class="cd-rec__meta">' + esc(it.meta) + '</span></div></div>' +
                '<div class="cd-sec"><div class="cd-sec__h"><b>Dónde se usa</b><span>' + esc(deps.length ? nB + ' bloquea' + (nB === 1 ? '' : 'n') + ' · ' + nW + ' aviso' + (nW === 1 ? '' : 's') : 'Sin dependencias') + '</span></div>' +
                (deps.length
                    ? '<ul class="cd-deps">' + deps.map(function (d) {
                        return '<li class="cd-dep' + (d.block ? ' is-block' : '') + '"><span class="cd-dep__ic">' + svg(d.block ? IC.bad : IC.warn, 15) + '</span><div class="cd-dep__t">' +
                            '<div class="cd-dep__r"><b>' + esc(d.t) + '</b><span class="cd-kind">' + (d.block ? 'Bloquea' : 'Aviso') + '</span><a class="cd-link" href="' + esc(d.url) + '">Ver →</a></div>' +
                            '<span class="cd-dep__e">' + esc(d.effect) + '</span></div></li>';
                    }).join('') + '</ul>'
                    : '<div class="cd-nodeps">No tiene dependencias: no aparece en otros documentos.</div>') + '</div>' +
                '<div class="cd-sec" role="radiogroup" aria-label="Qué hacer con el registro"><span class="cd-sec__t">¿Qué quieres hacer?</span>' +
                (canAlt() ? '<button type="button" role="radio" class="cd-opt" data-cd-opt="alt" aria-checked="' + (opt === 'alt') + '"><span class="cd-radio"><span></span></span><span class="cd-opt__t">' +
                    '<span class="cd-opt__n"><b>' + esc(ALT) + '</b><span class="cd-rec-badge">Recomendado</span></span><span class="cd-opt__d">' + esc(ALT_DESC) + '</span></span></button>' : '') +
                '<button type="button" role="radio" class="cd-opt" data-cd-opt="del" aria-checked="' + (opt === 'del') + '"' + (delDisabled(it) ? ' disabled' : '') + '><span class="cd-radio"><span></span></span><span class="cd-opt__t">' +
                '<span class="cd-opt__n"><b>' + VERB + '</b></span><span class="cd-opt__d">' + esc(DEL_DESC) + '</span>' + (why ? '<span class="cd-opt__why">' + esc(why) + '</span>' : '') + '</span></button></div>' +
                (needType ? '<label class="cd-type"><span class="cd-type__l">Escribe «' + esc(it.confirm) + '» para confirmar</span>' +
                    '<input type="text" data-cd-typed autocomplete="off" spellcheck="false" aria-label="Escribe «' + esc(it.confirm) + '» para confirmar" value="' + esc(st.typed) + '">' +
                    '<span class="cd-type__h' + (match ? ' is-ok' : '') + '" data-cd-hint>' + (match ? 'Coincide' : 'Escribe exactamente «' + esc(it.confirm) + '»') + '</span></label>' : '');
            $('[data-cd-body]').innerHTML = html;
            $('[data-cd-foot]').textContent = 'Esc cancela · Enter confirma la opción elegida';
            var isAlt = opt === 'alt' && canAlt();
            ok.textContent = isAlt ? ALT_BTN : VERB;
            ok.classList.toggle('is-alt', isAlt);
            ok.disabled = st.busy || (!isAlt && (delDisabled(it) || !match));
            var ti = $('[data-cd-typed]');
            if (ti) {
                ti.addEventListener('input', function () {
                    st.typed = ti.value;
                    var m = st.typed.trim() === it.confirm;
                    var h = $('[data-cd-hint]');
                    h.textContent = m ? 'Coincide' : 'Escribe exactamente «' + it.confirm + '»';
                    h.classList.toggle('is-ok', m);
                    ok.disabled = st.busy || !m;
                });
            }
        }

        function okIds() { return st.items.filter(function (i) { return i.can_delete; }).map(function (i) { return i.id; }); }
        function renderLote(ok) {
            var good = st.items.filter(function (i) { return i.can_delete; });
            var bad = st.items.filter(function (i) { return !i.can_delete; });
            var nDeact = bad.filter(function (i) { return st.deact[i.id]; }).length;
            $('[data-cd-title]').textContent = VERB + ' ' + good.length + ' de ' + st.items.length;
            $('[data-cd-sub]').textContent = bad.length ? bad.length + ' no se puede' + (bad.length > 1 ? 'n' : '') + ' eliminar definitivamente; revisa el motivo.' : 'Todos se pueden eliminar definitivamente.';
            $('[data-cd-body]').innerHTML =
                '<div class="cd-lote"><span class="cd-lote__h">SE PUEDEN ELIMINAR · ' + good.length + '</span>' +
                (good.length ? '<ul>' + good.map(function (i) { return '<li class="cd-ok"><span class="cd-ok__m">✓</span><b>' + esc(i.label) + '</b><span class="cd-ok__n">' + esc(i.meta) + '</span></li>'; }).join('') + '</ul>' : '') + '</div>' +
                (bad.length ? '<div class="cd-lote"><span class="cd-lote__h is-bad">NO SE PUEDEN ELIMINAR · ' + bad.length + '</span><ul class="is-bad">' + bad.map(function (i) {
                    var on = !!st.deact[i.id];
                    return '<li class="cd-bad"><span class="cd-bad__m">✕</span><span class="cd-bad__t"><b>' + esc(i.label) + '</b><span>Motivo: ' + esc(i.blockers.map(function (b) { return b.label; }).join(' · ')) + '</span></span>' +
                        (canAlt() ? '<button type="button" class="cd-sbtn' + (on ? ' is-on' : '') + '" data-cd-deact="' + i.id + '" aria-pressed="' + on + '">' + (on ? '✓ ' : '') + esc(ALT) + '</button>' : '') + '</li>';
                }).join('') + '</ul></div>' : '');
            $('[data-cd-foot]').textContent = nDeact ? 'Lo que pasa a Inactivo se puede deshacer desde la barra de estado.' : 'No se puede deshacer.';
            ok.textContent = VERB + ' ' + good.length;
            ok.classList.remove('is-alt');
            ok.disabled = st.busy || (!C.canDelete && !nDeact) || (good.length === 0 && nDeact === 0);
        }

        back.addEventListener('click', function (e) {
            if (e.target.closest('[data-cd-close]')) { close(); return; }
            var t = e.target.closest('[data-cd-tab]');
            if (t) { st.lote = t.getAttribute('data-cd-tab') === 'lote'; st.opt = ''; st.typed = ''; render(); return; }
            var op = e.target.closest('[data-cd-opt]');
            if (op && !op.disabled) { st.opt = op.getAttribute('data-cd-opt'); render(); var ti = $('[data-cd-typed]'); if (ti) ti.focus(); return; }
            var d = e.target.closest('[data-cd-deact]');
            if (d) { var id = +d.getAttribute('data-cd-deact'); st.deact[id] = !st.deact[id]; render(); return; }
            if (e.target.closest('[data-cd-ok]')) confirm();
        });

        function finish(res) {
            close(true);
            if (o.onDone) o.onDone(res);
        }
        function nameOf(id) { var it = st.items.filter(function (i) { return i.id === id; })[0]; return it ? it.label : ''; }

        function inactivate(list, done) {
            return fetchJson(C.inactivate, { method: 'POST', body: { ids: list } }).then(function (r) {
                if (!r.ok) { say((r.data && r.data.message) || 'No se pudo cambiar el estado.', 'bad'); return null; }
                return r.data;
            });
        }
        function offerUndo(data, text) {
            var statuses = data.undo.statuses || {};
            var items = data.undo.ids.map(function (id) { return { id: id, status: statuses[id] || 'active' }; });
            var undone = false;
            var undo = function () {
                if (undone) return; undone = true;
                if (toast && toast.close) toast.close();
                fetchJson(C.reactivate, { method: 'POST', body: { items: items } }).then(function (r) {
                    if (!r.ok) { say('No se pudo deshacer.', 'bad'); return; }
                    say('Se deshizo: ' + text.replace(/\.$/, ''), 'ok');
                    if (o.onDone) o.onDone({ deleted: [], inactivated: [], reactivated: r.data.reactivated });
                });
            };
            var toast = SAP.toast ? SAP.toast(text, { tone: 'ok', title: 'Hecho', timeout: 6000, action: { label: 'Deshacer', onClick: undo } }) : null;
            say('Hecho: ' + text.replace(/\.$/, '') + ' · Deshacer', 'ok', { actions: [{ label: 'Deshacer', onClick: undo }], timeout: 6000 });
        }

        function confirm() {
            if (st.busy) return;
            if (st.lote) { confirmLote(); return; }
            var it = one();
            if (curOpt() === 'alt' && canAlt()) {
                st.busy = true; render();
                inactivate([it.id]).then(function (data) {
                    st.busy = false;
                    if (!data) { render(); return; }
                    var text = '«' + it.label + '»: ' + ALT.toLowerCase() + '.';
                    finish({ deleted: [], inactivated: data.inactivated });
                    offerUndo(data, text);
                });
                return;
            }
            if (delDisabled(it)) return;
            if (st.typed.trim() !== it.confirm) { say('Escribe «' + it.confirm + '» para confirmar', 'bad'); return; }
            st.busy = true; render();
            fetchJson(C.destroy, { method: 'DELETE', body: { ids: [it.id], confirm: st.typed.trim() } }).then(function (r) {
                st.busy = false;
                if (!r.ok) { say((r.data && r.data.message) || 'No se eliminó.', 'bad'); render(); return; }
                finish({ deleted: r.data.deleted, inactivated: [] });
                var text = '«' + it.label + '» se eliminó.';
                if (SAP.toast) SAP.toast(text, { tone: 'ok', title: 'Eliminado definitivamente', timeout: 6000 });
                say('Eliminado definitivamente: ' + text.replace(/\.$/, ''), 'ok');
            });
        }

        function confirmLote() {
            var del = C.canDelete ? okIds() : [];
            var alt = st.items.filter(function (i) { return !i.can_delete && st.deact[i.id]; }).map(function (i) { return i.id; });
            if (!del.length && !alt.length) return;
            st.busy = true; render();
            var res = { deleted: [], inactivated: [] };
            var step1 = del.length
                ? fetchJson(C.destroy, { method: 'DELETE', body: { ids: del } }).then(function (r) {
                    if (!r.ok) { say((r.data && r.data.message) || 'No se eliminó.', 'bad'); return false; }
                    res.deleted = r.data.deleted; return true;
                })
                : Promise.resolve(true);
            step1.then(function (go) {
                if (!go) { st.busy = false; render(); return; }
                var step2 = alt.length ? inactivate(alt) : Promise.resolve(null);
                step2.then(function (data) {
                    st.busy = false;
                    if (data) res.inactivated = data.inactivated;
                    finish(res);
                    var text = res.deleted.length + ' de ' + st.items.length + ' registros' + (res.inactivated.length ? ' · ' + res.inactivated.length + ' con «' + ALT + '»' : '') + '.';
                    if (data) offerUndo(data, text);
                    else {
                        if (SAP.toast) SAP.toast(text, { tone: 'ok', title: 'Eliminado definitivamente', timeout: 6000 });
                        say('Eliminado definitivamente: ' + text.replace(/\.$/, ''), 'ok');
                    }
                });
            });
        }

        fetchJson(C.deps, { method: 'POST', body: { ids: ids } }).then(function (r) {
            if (!r.ok || !r.data || !r.data.items || !r.data.items.length) {
                close(true);
                say((r.data && r.data.message) || 'No se pudieron revisar las dependencias.', 'bad');
                return;
            }
            st.items = r.data.items;
            st.loading = false;
            render();
            var f = back.querySelector('[data-cd-typed]') || back.querySelector('[aria-checked="true"]') || back.querySelector('[data-cd-ok]');
            if (f) f.focus();
        });
    }

    window.ClientsDelete = { open: open };
})();
