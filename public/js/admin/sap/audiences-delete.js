/*
 * Audiencias v2 — Diálogo Eliminar (Comunicacion-audiences.dc.html: M.eliminar = {modo:'definitivo', confirmarCon:'name'},
 * sin alternativa ni papelera). Porte de leads-replies-delete.js (mismo diálogo del diseño) + confirmar escribiendo el
 * nombre (needType del diseño: «Escribe «nombre» para confirmar» · «Coincide»).
 * window.AudiencesDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids]}
 * «Dónde se usa» (GET eliminar/revisar?ids[]=…): lista de correo, miembros manuales y campañas; todo son avisos.
 */
(function () {
    'use strict';
    if (window.AudiencesDelete) return;
    var SAP = window.SAP = window.SAP || {};

        var VERB = 'Eliminar definitivamente';
    var DEL_DESC = 'Se elimina la audiencia (solo la definición y, si es personalizada, su lista de miembros). Los leads, conversaciones y clientes no se borran. La lista de correo vinculada se queda con sus miembros actuales.';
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
        var el = document.querySelector('[data-audiences-delete]');
        var g = function (k, def) { return el ? el.getAttribute(k) : def; };
        return {
            check: g('data-url-check', '/admin/audiencias-v2/eliminar/revisar'),
            apply: g('data-url-apply', '/admin/audiencias-v2/eliminar'),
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
        var st = { items: [], loading: true, lote: ids.length > 1, opt: '', busy: false, typed: '' };
        var prev = document.activeElement;

        var back = document.createElement('div');
        back.className = 'aud-back';
        back.innerHTML = '<section class="aud" role="alertdialog" aria-modal="true" aria-labelledby="aud-t">' +
            '<div class="aud-head"><span class="aud-head__ic">' + svg(IC.trash, 18) + '</span>' +
            '<div class="aud-head__t"><h2 id="aud-t" data-rd-title>Eliminar</h2><span data-rd-sub>Antes de confirmar, el sistema revisó dónde se usa.</span></div>' +
            '<div class="aud-tabs" role="tablist" aria-label="Caso" data-rd-tabs hidden></div>' +
            '<button type="button" class="aud-x" data-rd-close aria-label="Cerrar sin eliminar">' + svg(IC.x, 18) + '</button></div>' +
            '<div class="aud-body" data-rd-body><div class="aud-loading">Revisando dónde se usa…</div></div>' +
            '<div class="aud-foot"><span class="aud-foot__t" data-rd-foot></span>' +
            '<button type="button" class="aud-cancel" data-rd-close>Cancelar</button>' +
            '<button type="button" class="aud-ok-btn" data-rd-ok disabled>' + VERB + '</button></div></section>';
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
        /** Sin alternativa (M.eliminar no la trae): siempre «Eliminar definitivamente». */
        function canAlt() { return false; }
        function delDisabled(it) { return !C.canEdit || !it || !it.can_delete; }
        function curOpt() { return 'del'; }
        function typeOk(it) { return !!it && st.typed.trim() === String(it.label).trim(); }

        function render() {
            if (st.loading) return;
            var it = one();
            var tabs = $('[data-rd-tabs]');
            tabs.hidden = st.items.length < 2;
            if (st.items.length > 1) {
                tabs.innerHTML = [['one', 'Un registro', !st.lote], ['lote', 'En lote (' + st.items.length + ')', st.lote]].map(function (t) {
                    return '<button type="button" role="tab" class="aud-tab" data-rd-tab="' + t[0] + '" aria-selected="' + (t[2] ? 'true' : 'false') + '">' + esc(t[1]) + '</button>';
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
                .concat(it.warnings.map(function (w) { return { t: w.label, block: false, effect: w.effect_text || 'No impide; se conserva como está.' }; }));
            var why = !C.canEdit ? 'Tu rol no puede eliminar audiencias.' : '';
            var html =
                '<div class="aud-rec"><span class="aud-rec__ic">' + svg(IC.doc, 20, 1.6) + '</span><div class="aud-rec__t">' +
                '<div class="aud-rec__n"><b>' + esc(it.label) + '</b><span class="aud-pill" style="color:' + tone[0] + ';background:' + tone[1] + '"><span class="aud-pill__dot" style="background:' + tone[2] + '"></span>' + esc(it.status[0]) + '</span></div>' +
                '<span class="aud-rec__meta">' + esc(it.meta) + '</span></div></div>' +
                '<div class="aud-sec"><div class="aud-sec__h"><b>Dónde se usa</b><span>' + esc(deps.length ? nB + ' bloquea' + (nB === 1 ? '' : 'n') + ' · ' + nW + ' aviso' + (nW === 1 ? '' : 's') : 'Sin dependencias') + '</span></div>' +
                (deps.length
                    ? '<ul class="aud-deps">' + deps.map(function (d) {
                        return '<li class="aud-dep' + (d.block ? ' is-block' : '') + '"><span class="aud-dep__ic">' + svg(d.block ? IC.bad : IC.warn, 15) + '</span><div class="aud-dep__t">' +
                            '<div class="aud-dep__r"><b>' + esc(d.t) + '</b><span class="aud-kind">' + (d.block ? 'Bloquea' : 'Aviso') + '</span></div>' +
                            '<span class="aud-dep__e">' + esc(d.effect) + '</span></div></li>';
                    }).join('') + '</ul>'
                    : '<div class="aud-nodeps">No tiene dependencias: no aparece en otros documentos.</div>') + '</div>' +
                '<div class="aud-sec" role="radiogroup" aria-label="Qué hacer con el registro"><span class="aud-sec__t">¿Qué quieres hacer?</span>' +
                '<button type="button" role="radio" class="aud-opt" data-rd-opt="del" aria-checked="' + (opt === 'del') + '"' + (delDisabled(it) ? ' disabled' : '') + '><span class="aud-radio"><span></span></span><span class="aud-opt__t">' +
                '<span class="aud-opt__n"><b>' + VERB + '</b></span><span class="aud-opt__d">' + esc(DEL_DESC) + '</span>' + (why ? '<span class="aud-opt__why">' + esc(why) + '</span>' : '') + '</span></button></div>' +
                (delDisabled(it) ? '' : '<label class="aud-type"><span class="aud-type__l">Escribe «' + esc(it.label) + '» para confirmar</span>' +
                '<input class="aud-type__in" type="text" autocomplete="off" spellcheck="false" data-rd-typed value="' + esc(st.typed) + '" aria-label="Escribe «' + esc(it.label) + '» para confirmar">' +
                '<span class="aud-type__h' + (typeOk(it) ? ' is-ok' : '') + '" data-rd-hint>' + (typeOk(it) ? 'Coincide' : 'Escribe exactamente «' + esc(it.label) + '»') + '</span></label>');
            $('[data-rd-body]').innerHTML = html;
            $('[data-rd-foot]').textContent = 'Esc cancela · Enter confirma la opción elegida';
            var isAlt = opt === 'alt' && canAlt(it);
            ok.textContent = VERB;
            ok.classList.toggle('is-alt', isAlt);
            ok.disabled = st.busy || (!isAlt && (delDisabled(it) || !typeOk(it)));
        }

        function renderLote(ok) {
            var good = st.items.filter(function (i) { return i.can_delete; });
            var bad = st.items.filter(function (i) { return !i.can_delete; });
            $('[data-rd-title]').textContent = VERB + ' ' + good.length + ' de ' + st.items.length;
            $('[data-rd-sub]').textContent = bad.length ? bad.length + ' no se puede' + (bad.length > 1 ? 'n' : '') + ' eliminar definitivamente; revisa el motivo.' : 'Todos se pueden eliminar definitivamente.';
            $('[data-rd-body]').innerHTML =
                '<div class="aud-lote"><span class="aud-lote__h">SE PUEDEN ELIMINAR · ' + good.length + '</span>' +
                (good.length ? '<ul>' + good.map(function (i) { return '<li class="aud-ok"><span class="aud-ok__m">✓</span><b>' + esc(i.label) + '</b><span class="aud-ok__n">' + esc(i.meta) + '</span></li>'; }).join('') + '</ul>' : '') + '</div>' +
                (bad.length ? '<div class="aud-lote"><span class="aud-lote__h is-bad">NO SE PUEDEN ELIMINAR · ' + bad.length + '</span><ul class="is-bad">' + bad.map(function (i) {
                    return '<li class="aud-bad"><span class="aud-bad__m">✕</span><span class="aud-bad__t"><b>' + esc(i.label) + '</b><span>Motivo: ' + esc(i.blockers.map(function (b) { return b.label; }).join(' · ')) + '</span></span></li>';
                }).join('') + '</ul></div>' : '');
            $('[data-rd-foot]').textContent = 'No se puede deshacer.';
            ok.textContent = VERB + ' ' + good.length;
            ok.classList.remove('is-alt');
            ok.disabled = st.busy || !C.canEdit || good.length === 0;
            $('[data-rd-foot]').textContent = 'No se puede deshacer · los leads y clientes no se borran.';
        }

        back.addEventListener('input', function (e) {
            if (!e.target.matches('[data-rd-typed]')) return;
            st.typed = e.target.value;
            var it = one(), okk = typeOk(it), h = $('[data-rd-hint]');
            if (h) { h.textContent = okk ? 'Coincide' : 'Escribe exactamente «' + it.label + '»'; h.classList.toggle('is-ok', okk); }
            $('[data-rd-ok]').disabled = st.busy || delDisabled(it) || !okk;
        });

        back.addEventListener('click', function (e) {
            if (e.target.closest('[data-rd-close]')) { close(); return; }
            var t = e.target.closest('[data-rd-tab]');
            if (t) { st.lote = t.getAttribute('data-rd-tab') === 'lote'; st.opt = ''; st.typed = ''; render(); return; }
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
                if (!r.ok) { say(firstError(r.data, 'No se eliminó.'), 'bad'); return null; }
                return r.data;
            });
        }
        function confirm() {
            if (st.busy) return;
            var list = st.lote ? st.items.filter(function (i) { return i.can_delete; }) : [one()];
            if (!list.length || !list[0]) return;
            var isAlt = !st.lote && curOpt() === 'alt' && canAlt(list[0]);
            if (!isAlt && delDisabled(list[0])) return;
            if (!st.lote && !typeOk(list[0])) { say('Escribe «' + list[0].label + '» para confirmar', 'bad'); return; }
            st.busy = true; render();
            var idsNow = list.map(function (i) { return i.id; });
            post(idsNow, isAlt ? 'deactivate' : 'delete').then(function (data) {
                st.busy = false;
                if (!data) { render(); return; }
                finish({ deleted: data.deleted || idsNow });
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
            var f = back.querySelector('[data-rd-typed]') || back.querySelector('[data-rd-ok]');
            if (f) f.focus();
        });
    }

    window.AudiencesDelete = { open: open };
})();
