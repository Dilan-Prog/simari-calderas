/*
 * Respuestas rápidas v2 — Diálogo Eliminar (VentasCRM-leads-inbox--respuestas-rapidas.dc.html: M.eliminar =
 * {modo:'definitivo', alternativa:'Desactivar (desmarcar «Activa»): se oculta del compositor sin perderla'}).
 * Porte de pipelines-delete.js (mismo diálogo del diseño) sin «Mover a» ni confirmar escribiendo (el diseño de
 * Respuestas rápidas no pide confirmarCon). delNote: definitivo, sin papelera.
 * window.LeadsRepliesDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], deactivated: [ids]}
 * Pide al servidor «Dónde se usa» (GET eliminar/revisar?ids[]=…): todo son avisos, nada bloquea. Con una
 * respuesta activa se preselecciona la alternativa (Recomendado, con Deshacer ~6 s); «Eliminar definitivamente»
 * no se puede deshacer. Con varias: pestañas «Un registro / En lote (n)».
 */
(function () {
    'use strict';
    if (window.LeadsRepliesDelete) return;
    var SAP = window.SAP = window.SAP || {};

    var ALT = 'Desactivar (desmarcar «Activa»): se oculta del compositor sin perderla';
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
        var el = document.querySelector('[data-replies-delete]');
        var g = function (k, def) { return el ? el.getAttribute(k) : def; };
        return {
            check: g('data-url-check', '/admin/leads-v2/respuestas-rapidas/eliminar/revisar'),
            apply: g('data-url-apply', '/admin/leads-v2/respuestas-rapidas/eliminar'),
            bulk: g('data-url-bulk', '/admin/leads-v2/respuestas-rapidas/lote'),
            canEdit: g('data-can-edit', '1') === '1'
        };
    }
    function firstError(d, def) {
        if (d && d.errors) { var k = Object.keys(d.errors)[0]; if (k) return d.errors[k][0]; }
        return (d && d.message) || def;
    }

    function open(o) {
        o = o || {};
        var ids = (o.ids || []).map(Number).filter(Boolean);
        if (!ids.length) return;
        var C = conf();
        var st = { items: [], loading: true, lote: ids.length > 1, opt: '', busy: false };
        var prev = document.activeElement;

        var back = document.createElement('div');
        back.className = 'rrd-back';
        back.innerHTML = '<section class="rrd" role="alertdialog" aria-modal="true" aria-labelledby="rrd-t">' +
            '<div class="rrd-head"><span class="rrd-head__ic">' + svg(IC.trash, 18) + '</span>' +
            '<div class="rrd-head__t"><h2 id="rrd-t" data-rd-title>Eliminar</h2><span data-rd-sub>Antes de confirmar, el sistema revisó dónde se usa.</span></div>' +
            '<div class="rrd-tabs" role="tablist" aria-label="Caso" data-rd-tabs hidden></div>' +
            '<button type="button" class="rrd-x" data-rd-close aria-label="Cerrar sin eliminar">' + svg(IC.x, 18) + '</button></div>' +
            '<div class="rrd-body" data-rd-body><div class="rrd-loading">Revisando dónde se usa…</div></div>' +
            '<div class="rrd-foot"><span class="rrd-foot__t" data-rd-foot></span>' +
            '<button type="button" class="rrd-cancel" data-rd-close>Cancelar</button>' +
            '<button type="button" class="rrd-ok-btn" data-rd-ok disabled>' + VERB + '</button></div></section>';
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
                var ok = $('[data-rd-ok]'); if (!ok.disabled) confirm();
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
        /** La alternativa solo tiene sentido si hoy está activa. */
        function canAlt(it) { return C.canEdit && it && it.is_active; }
        function delDisabled(it) { return !C.canEdit || !it || !it.can_delete; }
        function curOpt() {
            if (st.opt) return st.opt;
            var it = one();
            return canAlt(it) && hasDeps(it) ? 'alt' : 'del';
        }

        function render() {
            if (st.loading) return;
            var it = one();
            var tabs = $('[data-rd-tabs]');
            tabs.hidden = st.items.length < 2;
            if (st.items.length > 1) {
                tabs.innerHTML = [['one', 'Un registro', !st.lote], ['lote', 'En lote (' + st.items.length + ')', st.lote]].map(function (t) {
                    return '<button type="button" role="tab" class="rrd-tab" data-rd-tab="' + t[0] + '" aria-selected="' + (t[2] ? 'true' : 'false') + '">' + esc(t[1]) + '</button>';
                }).join('');
            }
            var ok = $('[data-rd-ok]');
            if (st.lote) { renderLote(ok); return; }

            var opt = curOpt();
            var tone = TONES[it.status[1]] || TONES.neu;
            var nB = it.blockers.length, nW = it.warnings.length;
            $('[data-rd-title]').textContent = '¿' + VERB + ' «' + it.label + '»?';
            $('[data-rd-sub]').textContent = 'Antes de confirmar, el sistema revisó dónde se usa.';
            var deps = it.blockers.map(function (b) { return { t: b.label, block: true, effect: 'Impide eliminar definitivamente hasta resolverlo.' }; })
                .concat(it.warnings.map(function (w) { return { t: w.label, block: false, effect: w.effect_text || 'No impide; se conserva como está.', link: w.link || '' }; }));
            var why = !C.canEdit ? 'Tu rol no puede eliminar respuestas rápidas.' : '';
            var html =
                '<div class="rrd-rec"><span class="rrd-rec__ic">' + svg(IC.doc, 20, 1.6) + '</span><div class="rrd-rec__t">' +
                '<div class="rrd-rec__n"><b>' + esc(it.label) + '</b><span class="rrd-pill" style="color:' + tone[0] + ';background:' + tone[1] + '"><span class="rrd-pill__dot" style="background:' + tone[2] + '"></span>' + esc(it.status[0]) + '</span></div>' +
                '<span class="rrd-rec__meta">' + esc(it.meta) + '</span></div></div>' +
                '<div class="rrd-sec"><div class="rrd-sec__h"><b>Dónde se usa</b><span>' + esc(deps.length ? nB + ' bloquea' + (nB === 1 ? '' : 'n') + ' · ' + nW + ' aviso' + (nW === 1 ? '' : 's') : 'Sin dependencias') + '</span></div>' +
                (deps.length
                    ? '<ul class="rrd-deps">' + deps.map(function (d) {
                        return '<li class="rrd-dep' + (d.block ? ' is-block' : '') + '"><span class="rrd-dep__ic">' + svg(d.block ? IC.bad : IC.warn, 15) + '</span><div class="rrd-dep__t">' +
                            '<div class="rrd-dep__r"><b>' + esc(d.t) + '</b><span class="rrd-kind">' + (d.block ? 'Bloquea' : 'Aviso') + '</span>' + (d.link ? '<a class="rrd-link" href="' + esc(d.link) + '">Ver →</a>' : '') + '</div>' +
                            '<span class="rrd-dep__e">' + esc(d.effect) + '</span></div></li>';
                    }).join('') + '</ul>'
                    : '<div class="rrd-nodeps">No tiene dependencias: no aparece en otros documentos.</div>') + '</div>' +
                '<div class="rrd-sec" role="radiogroup" aria-label="Qué hacer con el registro"><span class="rrd-sec__t">¿Qué quieres hacer?</span>' +
                (canAlt(it) ? '<button type="button" role="radio" class="rrd-opt" data-rd-opt="alt" aria-checked="' + (opt === 'alt') + '"><span class="rrd-radio"><span></span></span><span class="rrd-opt__t">' +
                    '<span class="rrd-opt__n"><b>' + esc(ALT) + '</b><span class="rrd-rec-badge">Recomendado</span></span><span class="rrd-opt__d">' + esc(ALT_DESC) + '</span></span></button>' : '') +
                '<button type="button" role="radio" class="rrd-opt" data-rd-opt="del" aria-checked="' + (opt === 'del') + '"' + (delDisabled(it) ? ' disabled' : '') + '><span class="rrd-radio"><span></span></span><span class="rrd-opt__t">' +
                '<span class="rrd-opt__n"><b>' + VERB + '</b></span><span class="rrd-opt__d">' + esc(DEL_DESC) + '</span>' + (why ? '<span class="rrd-opt__why">' + esc(why) + '</span>' : '') + '</span></button></div>';
            $('[data-rd-body]').innerHTML = html;
            $('[data-rd-foot]').textContent = 'Esc cancela · Enter confirma la opción elegida';
            var isAlt = opt === 'alt' && canAlt(it);
            ok.textContent = isAlt ? ALT : VERB;
            ok.classList.toggle('is-alt', isAlt);
            ok.disabled = st.busy || (!isAlt && delDisabled(it));
        }

        function renderLote(ok) {
            var good = st.items.filter(function (i) { return i.can_delete; });
            var bad = st.items.filter(function (i) { return !i.can_delete; });
            $('[data-rd-title]').textContent = VERB + ' ' + good.length + ' de ' + st.items.length;
            $('[data-rd-sub]').textContent = bad.length ? bad.length + ' no se puede' + (bad.length > 1 ? 'n' : '') + ' eliminar definitivamente; revisa el motivo.' : 'Todos se pueden eliminar definitivamente.';
            $('[data-rd-body]').innerHTML =
                '<div class="rrd-lote"><span class="rrd-lote__h">SE PUEDEN ELIMINAR · ' + good.length + '</span>' +
                (good.length ? '<ul>' + good.map(function (i) { return '<li class="rrd-ok"><span class="rrd-ok__m">✓</span><b>' + esc(i.label) + '</b><span class="rrd-ok__n">' + esc(i.meta) + '</span></li>'; }).join('') + '</ul>' : '') + '</div>' +
                (bad.length ? '<div class="rrd-lote"><span class="rrd-lote__h is-bad">NO SE PUEDEN ELIMINAR · ' + bad.length + '</span><ul class="is-bad">' + bad.map(function (i) {
                    return '<li class="rrd-bad"><span class="rrd-bad__m">✕</span><span class="rrd-bad__t"><b>' + esc(i.label) + '</b><span>Motivo: ' + esc(i.blockers.map(function (b) { return b.label; }).join(' · ')) + '</span></span></li>';
                }).join('') + '</ul></div>' : '');
            $('[data-rd-foot]').textContent = 'No se puede deshacer.';
            ok.textContent = VERB + ' ' + good.length;
            ok.classList.remove('is-alt');
            ok.disabled = st.busy || !C.canEdit || good.length === 0;
        }

        back.addEventListener('click', function (e) {
            if (e.target.closest('[data-rd-close]')) { close(); return; }
            var t = e.target.closest('[data-rd-tab]');
            if (t) { st.lote = t.getAttribute('data-rd-tab') === 'lote'; st.opt = ''; render(); return; }
            var op = e.target.closest('[data-rd-opt]');
            if (op && !op.disabled) { st.opt = op.getAttribute('data-rd-opt'); render(); var f = back.querySelector('[data-rd-opt][aria-checked="true"]'); if (f) f.focus(); return; }
            if (e.target.closest('[data-rd-ok]')) confirm();
        });

        function finish(res) {
            close(true);
            if (o.onDone) o.onDone(res);
        }
        function post(list, action) {
            return fetchJson(C.apply, { method: 'POST', body: { ids: list, action: action } }).then(function (r) {
                if (!r.ok) { say(firstError(r.data, action === 'delete' ? 'No se eliminó.' : 'No se pudo desactivar.'), 'bad'); return null; }
                return r.data;
            });
        }
        /** Deshacer la alternativa (Desactivar) = Activar en lote. */
        function offerUndo(list, text) {
            var undone = false;
            var toast;
            var undo = function () {
                if (undone) return; undone = true;
                if (toast && toast.close) toast.close();
                fetchJson(C.bulk, { method: 'POST', body: { action: 'activate', ids: list } }).then(function (r) {
                    if (!r.ok) { say(firstError(r.data, 'No se pudo deshacer.'), 'bad'); return; }
                    say('Se deshizo: ' + text.replace(/\.$/, ''), 'ok');
                    if (o.onDone) o.onDone({ deleted: [], deactivated: [], reactivated: list });
                });
            };
            toast = SAP.toast ? SAP.toast(text, { tone: 'ok', title: 'Hecho', timeout: 6000, action: { label: 'Deshacer', onClick: undo } }) : null;
            say('Hecho: ' + text.replace(/\.$/, '') + ' · Deshacer', 'ok', { actions: [{ label: 'Deshacer', onClick: undo }], timeout: 6000 });
        }

        function confirm() {
            if (st.busy) return;
            var list = st.lote ? st.items.filter(function (i) { return i.can_delete; }) : [one()];
            if (!list.length || !list[0]) return;
            var isAlt = !st.lote && curOpt() === 'alt' && canAlt(list[0]);
            if (!isAlt && delDisabled(list[0])) return;
            st.busy = true; render();
            var idsNow = list.map(function (i) { return i.id; });
            post(idsNow, isAlt ? 'deactivate' : 'delete').then(function (data) {
                st.busy = false;
                if (!data) { render(); return; }
                if (isAlt) {
                    var text = '«' + list[0].label + '»: ' + ALT.charAt(0).toLowerCase() + ALT.slice(1) + '.';
                    finish({ deleted: [], deactivated: idsNow });
                    offerUndo(idsNow, text);
                    return;
                }
                finish({ deleted: data.deleted || idsNow, deactivated: [] });
                var txt = st.lote ? (data.deleted || idsNow).length + ' de ' + st.items.length + ' registros.' : '«' + list[0].label + '» se eliminó.';
                if (SAP.toast) SAP.toast(txt, { tone: 'ok', title: 'Eliminado definitivamente', timeout: 6000 });
                say('Eliminado definitivamente: ' + txt.replace(/\.$/, ''), 'ok');
            });
        }

        var qs = ids.map(function (id) { return 'ids[]=' + encodeURIComponent(id); }).join('&');
        fetchJson(C.check + (C.check.indexOf('?') >= 0 ? '&' : '?') + qs).then(function (r) {
            var items = r.ok && r.data && r.data.items ? r.data.items : [];
            if (!items.length) {
                close(true);
                say((r.data && r.data.message) || 'No se pudieron revisar las dependencias.', 'bad');
                return;
            }
            st.items = items;
            st.lote = items.length > 1;
            st.loading = false;
            render();
            var f = back.querySelector('[aria-checked="true"]') || back.querySelector('[data-rd-ok]');
            if (f) f.focus();
        });
    }

    window.LeadsRepliesDelete = { open: open };
})();
