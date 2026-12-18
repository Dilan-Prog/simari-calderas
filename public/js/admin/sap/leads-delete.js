/*
 * Bandeja de leads v2 — Diálogo Eliminar (VentasCRM-leads-inbox.dc.html: M.eliminar = {modo:'desactivar',
 * alternativa:'Cerrar conversación: …', deps:[…] (ninguna bloquea)}). Porte de pipelines-delete.js (mismo diálogo
 * del diseño). Hoy un lead no se borra: las dos opciones CIERRAN la conversación (LeadService::closeInbox) y
 * «Deshacer» la reabre (LeadService::reopenInbox). Nada se elimina.
 *
 *   window.LeadsV2Delete.open(ids:number[], { onDone?: function (res) {} })   res = {closed:[ids], reopened?:[ids]}
 *
 * Las URL salen de los data-* del elemento [data-leads-delete] (partials/delete-dialog.blade.php).
 */
(function () {
    'use strict';
    if (window.LeadsV2Delete) return;
    var SAP = window.SAP = window.SAP || {};

    var VERB = 'Desactivar';
    var DEL_DESC = 'Deja de estar disponible para usarse, pero conserva su historial y sus documentos. Se reactiva cuando quieras.';
    var ALT_DESC = 'Conserva el registro, sus documentos y su historial. Se revierte cuando quieras.';
    var TONES = {
        ok: ['#15803d', '#e6f4ea', '#16a34a'], bad: ['#b91c1c', '#fde8e8', '#dc2626'], warn: ['#a16207', '#fef3c7', '#f59e0b'],
        info: ['#1d4ed8', '#e8effd', '#2563eb'], neu: ['#4b5563', '#f0f1f3', '#9ca3af'], brand: ['#c2410c', '#ffedd5', '#f97316']
    };
    var IC = {
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        x: 'M18 6 6 18M6 6l12 12',
        msg: 'M7.9 20A9 9 0 1 0 4 16.1L2 22Z',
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
        var el = document.querySelector('[data-leads-delete]');
        var g = function (k, def) { var v = el ? el.getAttribute(k) : null; return v === null || v === undefined ? def : v; };
        return {
            check: g('data-url-check', '/admin/leads-v2/eliminar/revisar'),
            apply: g('data-url-apply', '/admin/leads-v2/eliminar'),
            undo: g('data-url-undo', '/admin/leads-v2/eliminar/deshacer'),
            inbox: g('data-inbox', ''),
            canEdit: g('data-can-edit', '1') === '1'
        };
    }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function firstError(d, def) {
        if (d && d.errors) { var k = Object.keys(d.errors)[0]; if (k) return d.errors[k][0]; }
        return (d && d.message) || def;
    }
    // Diseño (diálogo Eliminar, 14 dic): la opción alternativa se nombra corto («Cerrar conversación») y el resto del
    // texto («Sale de la bandeja…») pasa a ser su descripción; el botón confirma con ese mismo nombre corto.
    function shortAlt(alt) { var a = String(alt || ''), k = a.search(/: | \(| — /); return (k > 0 ? a.slice(0, k) : a).trim() || 'Cerrar conversación'; }
    function altRest(alt) {
        var a = String(alt || ''), k = a.search(/: | \(| — /); if (k <= 0) return '';
        return a.slice(k).replace(/^(: | — )/, '').replace(/^\((.*)\)$/, '$1').trim().replace(/^./, function (c) { return c.toUpperCase(); });
    }

    /** open(ids, {onDone}) — también acepta open({ids, onDone}) como pipelines-delete.js. */
    function open(idsOrOpts, maybe) {
        var o = Array.isArray(idsOrOpts) ? Object.assign({ ids: idsOrOpts }, maybe || {}) : (idsOrOpts || {});
        var ids = (o.ids || []).map(Number).filter(Boolean);
        if (!ids.length) return;
        var C = conf();
        var st = { items: [], loading: true, lote: ids.length > 1, opt: '', busy: false, alt: '', supported: true };
        var prev = document.activeElement;

        var back = document.createElement('div');
        back.className = 'ld-back';
        back.innerHTML = '<section class="ld" tabindex="-1" role="alertdialog" aria-modal="true" aria-labelledby="ld-t">' +
            '<div class="ld-head"><span class="ld-head__ic">' + svg(IC.trash, 18) + '</span>' +
            '<div class="ld-head__t"><h2 id="ld-t" data-ld-title>' + VERB + '</h2><span data-ld-sub>Antes de confirmar, el sistema revisó dónde se usa.</span></div>' +
            '<div class="ld-tabs" role="tablist" aria-label="Caso" data-ld-tabs hidden></div>' +
            '<button type="button" class="ld-x" data-ld-close aria-label="Cerrar sin eliminar">' + svg(IC.x, 18) + '</button></div>' +
            '<div class="ld-body" data-ld-body><div class="ld-loading">Revisando dónde se usa…</div></div>' +
            '<div class="ld-foot"><span class="ld-foot__t" data-ld-foot></span>' +
            '<button type="button" class="ld-cancel" data-ld-close title="Cancelar (Esc)">Cancelar</button>' +
            '<button type="button" class="ld-ok-btn" data-ld-ok disabled>' + VERB + '</button></div></section>';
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
                var ok = $('[data-ld-ok]'); if (!ok.disabled) confirm();
                return;
            }
            if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !st.lote && !st.loading && e.target.tagName !== 'INPUT') {
                var it0 = one(); if (!it0 || blockedWhy(it0)) return;
                e.preventDefault(); st.opt = curOpt() === 'alt' ? 'del' : 'alt'; render();
                var on = back.querySelector('[data-ld-opt="' + st.opt + '"]'); if (on) on.focus();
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
        function setFoot(t) { var f = $('[data-ld-foot]'); f.textContent = t; f.title = t; }
        function blockedWhy(it) {
            if (!C.canEdit) return 'Tu rol no puede cerrar conversaciones.';
            if (!st.supported) return 'Cerrar conversación aún no está disponible: falta actualizar la base de datos.';
            if (it && it.closed) return 'La conversación ya está cerrada: se reabre con «Reabrir» o cuando el cliente vuelve a escribir.';
            return '';
        }
        function curOpt() { return st.opt || (one() && one().deps.length ? 'alt' : 'del'); }

        function render() {
            if (st.loading) return;
            var it = one();
            var tabs = $('[data-ld-tabs]');
            tabs.hidden = ids.length < 2;
            if (ids.length > 1) {
                tabs.innerHTML = [['one', 'Un registro', !st.lote], ['lote', 'En lote (' + st.items.length + ')', st.lote]].map(function (t) {
                    return '<button type="button" role="tab" class="ld-tab" data-ld-tab="' + t[0] + '" aria-selected="' + (t[2] ? 'true' : 'false') + '">' + esc(t[1]) + '</button>';
                }).join('');
            }
            var ok = $('[data-ld-ok]');
            if (st.lote) { renderLote(ok); return; }

            var opt = curOpt();
            var tone = TONES[it.status[1]] || TONES.neu;
            var why = blockedWhy(it);
            var nW = it.deps.length;
            $('[data-ld-title]').textContent = '¿' + VERB + ' «' + it.label + '»?';
            $('[data-ld-sub]').textContent = 'Antes de confirmar, el sistema revisó dónde se usa.';
            var html =
                '<div class="ld-rec"><span class="ld-rec__ic">' + svg(IC.msg, 20, 1.6) + '</span><div class="ld-rec__t">' +
                '<div class="ld-rec__n"><b>' + esc(it.label) + '</b><span class="ld-pill" style="color:' + tone[0] + ';background:' + tone[1] + '"><span class="ld-pill__dot" style="background:' + tone[2] + '"></span>' + esc(it.status[0]) + '</span></div>' +
                '<span class="ld-rec__meta">' + esc(it.meta) + '</span></div></div>' +
                '<div class="ld-sec"><div class="ld-sec__h"><b>Dónde se usa</b><span>' + esc(nW ? '0 bloquean · ' + nW + ' aviso' + (nW === 1 ? '' : 's') : 'Sin dependencias') + '</span></div>' +
                (nW
                    ? '<ul class="ld-deps">' + it.deps.map(function (d) {
                        return '<li class="ld-dep"><span class="ld-dep__ic">' + svg(IC.warn, 15) + '</span><div class="ld-dep__t">' +
                            '<div class="ld-dep__r"><b>' + esc(d.t) + '</b><span class="ld-kind">Aviso</span>' + (d.url ? '<a class="ld-link" href="' + esc(d.url) + '">Ver →</a>' : '') + '</div>' +
                            '<span class="ld-dep__e">' + esc(d.effect || 'No impide; se conserva como está.') + '</span></div></li>';
                    }).join('') + '</ul>'
                    : '<div class="ld-nodeps">No tiene dependencias.</div>') + '</div>' +
                '<div class="ld-sec" role="radiogroup" aria-label="Qué hacer con el registro"><span class="ld-sec__t">¿Qué quieres hacer?</span>' +
                '<button type="button" role="radio" class="ld-opt" data-ld-opt="alt" aria-checked="' + (opt === 'alt') + '"' + (why ? ' disabled' : '') + '><span class="ld-radio"><span></span></span><span class="ld-opt__t">' +
                '<span class="ld-opt__n"><b>' + esc(shortAlt(st.alt)) + '</b><span class="ld-rec-badge">Recomendado</span></span><span class="ld-opt__d">' + esc(altRest(st.alt) || ALT_DESC) + '</span></span></button>' +
                '<button type="button" role="radio" class="ld-opt" data-ld-opt="del" aria-checked="' + (opt === 'del') + '"' + (why ? ' disabled' : '') + '><span class="ld-radio"><span></span></span><span class="ld-opt__t">' +
                '<span class="ld-opt__n"><b>' + VERB + '</b></span><span class="ld-opt__d">' + esc(DEL_DESC) + '</span>' + (why ? '<span class="ld-opt__why">' + esc(why) + '</span>' : '') + '</span></button></div>';
            $('[data-ld-body]').innerHTML = html;
            var isAlt = opt === 'alt';
            var okL = isAlt ? shortAlt(st.alt) : VERB;
            setFoot('Esc cancela · Enter confirma «' + okL + '»' + (why ? '' : ' · ↑↓ cambia de opción'));
            ok.textContent = okL;
            ok.title = okL + ' (Enter)';
            ok.classList.toggle('is-alt', isAlt);
            ok.classList.toggle('is-deact', !isAlt);
            ok.disabled = st.busy || !!why;
        }

        function renderLote(ok) {
            var good = st.items.filter(function (i) { return !i.closed; });
            var done = st.items.filter(function (i) { return i.closed; });
            var why = blockedWhy(null);
            $('[data-ld-title]').textContent = VERB + ' ' + good.length + ' de ' + st.items.length;
            $('[data-ld-sub]').textContent = done.length ? done.length + ' ya ' + (done.length > 1 ? 'tienen' : 'tiene') + ' la conversación cerrada.' : 'Todos se pueden ' + VERB.toLowerCase() + '.';
            $('[data-ld-body]').innerHTML =
                '<div class="ld-lote"><span class="ld-lote__h">SE PUEDEN ELIMINAR · ' + good.length + '</span>' +
                (good.length ? '<ul>' + good.map(function (i) { return '<li class="ld-ok"><span class="ld-ok__m">✓</span><b>' + esc(i.label) + '</b><span class="ld-ok__n">' + esc(i.meta) + '</span></li>'; }).join('') + '</ul>' : '') + '</div>' +
                (done.length ? '<div class="ld-lote"><span class="ld-lote__h is-bad">NO SE PUEDEN ELIMINAR · ' + done.length + '</span><ul class="is-bad">' + done.map(function (i) {
                    return '<li class="ld-bad"><span class="ld-bad__m">✕</span><span class="ld-bad__t"><b>' + esc(i.label) + '</b><span>Motivo: la conversación ya está cerrada</span></span></li>';
                }).join('') + '</ul></div>' : '') +
                (why ? '<p class="ld-opt__why">' + esc(why) + '</p>' : '');
            setFoot('Se puede deshacer desde la barra de estado · Esc cancela · Enter confirma «' + VERB + ' ' + good.length + '»');
            ok.textContent = VERB + ' ' + good.length;
            ok.title = VERB + ' ' + good.length + ' (Enter)';
            ok.classList.remove('is-alt');
            ok.classList.add('is-deact');
            ok.disabled = st.busy || !!why || good.length === 0;
        }

        back.addEventListener('click', function (e) {
            if (e.target.closest('[data-ld-close]')) { close(); return; }
            var t = e.target.closest('[data-ld-tab]');
            if (t) { st.lote = t.getAttribute('data-ld-tab') === 'lote'; st.opt = ''; render(); return; }
            var op = e.target.closest('[data-ld-opt]');
            if (op && !op.disabled) { st.opt = op.getAttribute('data-ld-opt'); render(); return; }
            if (e.target.closest('[data-ld-ok]')) confirm();
        });

        function offerUndo(list, text) {
            var undone = false;
            var toast;
            var undo = function () {
                if (undone) return; undone = true;
                if (toast && toast.close) toast.close();
                fetchJson(C.undo, { method: 'POST', body: { ids: list } }).then(function (r) {
                    if (!r.ok) { say(firstError(r.data, 'No se pudo reabrir.'), 'bad'); return; }
                    say('Se deshizo: ' + String(r.data.message).replace(/\.$/, ''), 'ok');
                    if (o.onDone) o.onDone({ closed: [], reopened: r.data.reopened || list });
                });
            };
            toast = SAP.toast ? SAP.toast(text, { tone: 'ok', title: 'Desactivado', timeout: 6000, action: { label: 'Deshacer', onClick: undo } }) : null;
            say('Desactivado: ' + text.replace(/\.$/, '') + ' · Deshacer', 'ok', { actions: [{ label: 'Deshacer', onClick: undo }], timeout: 6000 });
        }

        function confirm() {
            if (st.busy) return;
            var list = st.lote ? st.items.filter(function (i) { return !i.closed; }).map(function (i) { return i.id; }) : [one().id];
            if (!list.length || blockedWhy(st.lote ? null : one())) return;
            st.busy = true; render();
            fetchJson(C.apply, { method: 'POST', body: { ids: list } }).then(function (r) {
                st.busy = false;
                if (!r.ok) { say(firstError(r.data, 'No se cerró la conversación.'), 'bad'); render(); return; }
                close(true);
                var closed = r.data.closed || [];
                if (o.onDone) o.onDone({ closed: closed });
                var text = st.lote ? closed.length + ' de ' + st.items.length + ' registros.' : String(r.data.message);
                if (closed.length) offerUndo(closed, text);
                else say(text, 'info');
            });
        }

        var p = new URLSearchParams();
        ids.forEach(function (id) { p.append('ids[]', id); });
        if (C.inbox) p.set('inbox', C.inbox);
        fetchJson(C.check + (C.check.indexOf('?') >= 0 ? '&' : '?') + p.toString()).then(function (r) {
            if (!r.ok || !r.data || !(r.data.items || []).length) {
                close(true);
                say(firstError(r.data, 'No se pudieron revisar las dependencias.'), 'bad');
                return;
            }
            st.items = r.data.items;
            st.alt = r.data.alt || 'Cerrar conversación';
            st.supported = r.data.supported !== false;
            st.loading = false;
            render();
            var f = back.querySelector('[aria-checked="true"]:not([disabled])') || back.querySelector('[data-ld-ok]');
            if (f) f.focus();
        });
    }

    window.LeadsV2Delete = { open: open };
})();
