/*
 * Pipelines v2 — Diálogo Eliminar (VentasCRM-pipeline.dc.html: M.eliminar = {modo:'definitivo',
 * alternativa:'Desactivar el pipeline', confirmarCon:'name'}). Porte de clients-delete.js (mismo diálogo del
 * diseño) con «Mover negocios a» (delNote: «Antes de eliminar, los negocios se mueven al pipeline que elijas»).
 * window.PipelinesDelete.open({ ids: [..], onDone: function (res) {} })  →  res = {deleted: [ids], deactivated: [ids]}
 * Pide al servidor «Dónde se usa» (GET /{id}/dependencias), ofrece «Desactivar el pipeline» (Recomendado,
 * preseleccionada con dependencias, con Deshacer ~6 s) o «Eliminar definitivamente» (pide el nombre y, si tiene
 * negocios o conversaciones, el pipeline destino). Con varios registros: pestañas «Un registro / En lote (n)».
 */
(function () {
    'use strict';
    if (window.PipelinesDelete) return;
    var SAP = window.SAP = window.SAP || {};

    var ALT = 'Desactivar el pipeline';
    var ALT_DESC = 'Deja de aparecer al crear negocios; conserva sus etapas, negocios e historial. Se revierte cuando quieras.';
    var VERB = 'Eliminar definitivamente';
    var DEL_DESC = 'No se puede deshacer. El historial conserva solo el registro de que existió.';
    var DEL_NOTE = 'Antes de eliminar, los negocios se mueven al pipeline que elijas. Queda registrado en Auditoría.';
    var TONES = {
        ok: ['#15803d', '#e6f4ea', '#16a34a'], bad: ['#b91c1c', '#fde8e8', '#dc2626'], warn: ['#a16207', '#fef3c7', '#f59e0b'],
        info: ['#1d4ed8', '#e8effd', '#2563eb'], neu: ['#4b5563', '#f0f1f3', '#9ca3af'], brand: ['#c2410c', '#ffedd5', '#f97316']
    };
    var IC = {
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        x: 'M18 6 6 18M6 6l12 12',
        layers: 'm12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83ZM2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17',
        bad: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        warn: 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        ok: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM9 12l2 2 4-4',
        search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35'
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
        var el = document.querySelector('[data-pipelines-delete]');
        var g = function (k, def) { return el ? el.getAttribute(k) : def; };
        return {
            deps: g('data-url-deps', '/admin/pipelines-v2/__ID__/dependencias'),
            destroy: g('data-url-destroy', '/admin/pipelines-v2/__ID__'),
            bulk: g('data-url-bulk', '/admin/pipelines-v2/lote'),
            f4: g('data-url-f4', '/admin/pipelines-v2/f4/pipelines'),
            canEdit: g('data-can-edit', '1') === '1',
            canDelete: g('data-can-delete', '1') === '1'
        };
    }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function firstError(d, def) {
        if (d && d.errors) { var k = Object.keys(d.errors)[0]; if (k) return d.errors[k][0]; }
        return (d && d.message) || def;
    }

    function open(o) {
        o = o || {};
        var ids = (o.ids || []).map(Number).filter(Boolean);
        if (!ids.length) return;
        var C = conf();
        var st = { items: [], loading: true, lote: ids.length > 1, opt: '', typed: '', target: null, deact: {}, busy: false };
        var prev = document.activeElement;

        var back = document.createElement('div');
        back.className = 'pd-back';
        back.innerHTML = '<section class="pd" role="alertdialog" aria-modal="true" aria-labelledby="pd-t">' +
            '<div class="pd-head"><span class="pd-head__ic">' + svg(IC.trash, 18) + '</span>' +
            '<div class="pd-head__t"><h2 id="pd-t" data-pd-title>Eliminar</h2><span data-pd-sub>Antes de confirmar, el sistema revisó dónde se usa.</span></div>' +
            '<div class="pd-tabs" role="tablist" aria-label="Caso" data-pd-tabs hidden></div>' +
            '<button type="button" class="pd-x" data-pd-close aria-label="Cerrar sin eliminar">' + svg(IC.x, 18) + '</button></div>' +
            '<div class="pd-body" data-pd-body><div class="pd-loading">Revisando dónde se usa…</div></div>' +
            '<div class="pd-foot"><span class="pd-foot__t" data-pd-foot></span>' +
            '<button type="button" class="pd-cancel" data-pd-close>Cancelar</button>' +
            '<button type="button" class="pd-ok-btn" data-pd-ok disabled>' + VERB + '</button></div></section>';
        document.body.appendChild(back);
        var $ = function (s) { return back.querySelector(s); };

        function close(silent) {
            back.remove();
            document.removeEventListener('keydown', onKey, true);
            if (!silent) say('No se eliminó nada', 'info');
            if (prev && prev.focus) prev.focus();
        }
        function onKey(e) {
            if (document.querySelector('.sap-vh')) return;  // la ayuda F4 «Mover negocios a» atiende sus teclas
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); return; }
            if (e.key === 'Enter' && !e.shiftKey && !(e.target.tagName === 'BUTTON' || e.target.tagName === 'A')) {
                e.preventDefault(); e.stopPropagation();
                var ok = $('[data-pd-ok]'); if (!ok.disabled) confirm();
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
        function canAlt(it) { return C.canEdit && it && it.is_active; }
        /** Con «Mover negocios a» elegido, los negocios dejan de bloquear. */
        function resolvable(it) { return it && it.needs_target && it.targets && it.targets.length > 0; }
        function delDisabled(it) { return !C.canDelete || !it || (!it.can_delete && !(resolvable(it) && st.target)); }
        function curOpt() {
            if (st.opt) return st.opt;
            var it = one();
            return canAlt(it) && (hasDeps(it) || !C.canDelete) ? 'alt' : 'del';
        }

        function render() {
            if (st.loading) return;
            var it = one();
            var tabs = $('[data-pd-tabs]');
            tabs.hidden = ids.length < 2;
            if (ids.length > 1) {
                tabs.innerHTML = [['one', 'Un registro', !st.lote], ['lote', 'En lote (' + st.items.length + ')', st.lote]].map(function (t) {
                    return '<button type="button" role="tab" class="pd-tab" data-pd-tab="' + t[0] + '" aria-selected="' + (t[2] ? 'true' : 'false') + '">' + esc(t[1]) + '</button>';
                }).join('');
            }
            var ok = $('[data-pd-ok]');
            if (st.lote) { renderLote(ok); return; }

            var opt = curOpt();
            var tone = TONES[it.status[1]] || TONES.neu;
            var nB = it.blockers.length, nW = it.warnings.length;
            var moved = st.target && resolvable(it);
            $('[data-pd-title]').textContent = '¿' + VERB + ' «' + it.label + '»?';
            $('[data-pd-sub]').textContent = 'Antes de confirmar, el sistema revisó dónde se usa.';
            var deps = it.blockers.map(function (b) {
                return { t: b.label, block: !moved, done: moved, url: b.url, effect: moved ? 'Se mueven a «' + st.target.label + '» con su historial.' : 'Impide eliminar definitivamente hasta resolverlo.' };
            }).concat(it.warnings.map(function (w) { return { t: w.label, block: false, url: w.url, effect: w.effect_text }; }));
            var why = '';
            if (!C.canDelete) why = 'Tu rol no puede eliminar pipelines.';
            else if (nB && !moved) {
                why = 'No se puede eliminar definitivamente: ' + it.blockers.map(function (b) { return b.label; }).join(' · ') + '. ' +
                    (resolvable(it) ? 'Elige en «Mover negocios a» el pipeline que los recibe' : 'No hay otro pipeline de ' + it.channel_label + ' con etapas: crea uno') +
                    (canAlt(it) ? ' o usa «' + ALT + '».' : '.');
            }
            var needType = opt === 'del' && !delDisabled(it);
            var match = st.typed.trim() === it.confirm;
            var html =
                '<div class="pd-rec"><span class="pd-rec__ic">' + svg(IC.layers, 20, 1.6) + '</span><div class="pd-rec__t">' +
                '<div class="pd-rec__n"><b>' + esc(it.label) + '</b><span class="pd-pill" style="color:' + tone[0] + ';background:' + tone[1] + '"><span class="pd-pill__dot" style="background:' + tone[2] + '"></span>' + esc(it.status[0]) + '</span></div>' +
                '<span class="pd-rec__meta">' + esc(it.meta) + '</span></div></div>' +
                '<div class="pd-sec"><div class="pd-sec__h"><b>Dónde se usa</b><span>' + esc(deps.length ? (moved ? 0 : nB) + ' bloquea' + ((moved ? 0 : nB) === 1 ? '' : 'n') + ' · ' + nW + ' aviso' + (nW === 1 ? '' : 's') : 'Sin dependencias') + '</span></div>' +
                (deps.length
                    ? '<ul class="pd-deps">' + deps.map(function (d) {
                        return '<li class="pd-dep' + (d.block ? ' is-block' : '') + (d.done ? ' is-done' : '') + '"><span class="pd-dep__ic">' + svg(d.done ? IC.ok : (d.block ? IC.bad : IC.warn), 15) + '</span><div class="pd-dep__t">' +
                            '<div class="pd-dep__r"><b>' + esc(d.t) + '</b><span class="pd-kind">' + (d.done ? 'Se mueven' : (d.block ? 'Bloquea' : 'Aviso')) + '</span>' + (d.url ? '<a class="pd-link" href="' + esc(d.url) + '">Ver →</a>' : '') + '</div>' +
                            '<span class="pd-dep__e">' + esc(d.effect) + '</span></div></li>';
                    }).join('') + '</ul>'
                    : '<div class="pd-nodeps">No tiene dependencias: no tiene negocios ni otros registros ligados.</div>') + '</div>' +
                (it.needs_target && C.canDelete
                    ? '<div class="pd-sec pd-move"><span class="pd-sec__t">Mover negocios a</span>' +
                      '<span class="pd-move__note">' + esc(DEL_NOTE) + '</span>' +
                      '<div class="pd-move__f"><button type="button" class="pd-move__in" data-pd-target ' + (resolvable(it) ? '' : 'disabled ') + 'aria-label="Mover negocios a (F4)">' +
                      '<span class="' + (st.target ? '' : 'is-ph') + '">' + esc(st.target ? st.target.label : (resolvable(it) ? 'Elegir pipeline de ' + it.channel_label + '… (F4)' : 'Sin otro pipeline de ' + it.channel_label + ' con etapas')) + '</span>' +
                      '<span class="pd-move__btn" aria-hidden="true">' + svg(IC.search, 15) + '</span></button>' +
                      (st.target ? '<button type="button" class="pd-move__clear" data-pd-target-clear aria-label="Quitar destino">' + svg(IC.x, 14) + '</button>' : '') + '</div></div>'
                    : '') +
                '<div class="pd-sec" role="radiogroup" aria-label="Qué hacer con el registro"><span class="pd-sec__t">¿Qué quieres hacer?</span>' +
                (canAlt(it) ? '<button type="button" role="radio" class="pd-opt" data-pd-opt="alt" aria-checked="' + (opt === 'alt') + '"><span class="pd-radio"><span></span></span><span class="pd-opt__t">' +
                    '<span class="pd-opt__n"><b>' + esc(ALT) + '</b><span class="pd-rec-badge">Recomendado</span></span><span class="pd-opt__d">' + esc(ALT_DESC) + '</span></span></button>' : '') +
                '<button type="button" role="radio" class="pd-opt" data-pd-opt="del" aria-checked="' + (opt === 'del') + '"' + (delDisabled(it) ? ' disabled' : '') + '><span class="pd-radio"><span></span></span><span class="pd-opt__t">' +
                '<span class="pd-opt__n"><b>' + VERB + '</b></span><span class="pd-opt__d">' + esc(DEL_DESC) + '</span>' + (why ? '<span class="pd-opt__why">' + esc(why) + '</span>' : '') + '</span></button></div>' +
                (needType ? '<label class="pd-type"><span class="pd-type__l">Escribe «' + esc(it.confirm) + '» para confirmar</span>' +
                    '<input type="text" data-pd-typed autocomplete="off" spellcheck="false" aria-label="Escribe «' + esc(it.confirm) + '» para confirmar" value="' + esc(st.typed) + '">' +
                    '<span class="pd-type__h' + (match ? ' is-ok' : '') + '" data-pd-hint>' + (match ? 'Coincide' : 'Escribe exactamente «' + esc(it.confirm) + '»') + '</span></label>' : '');
            $('[data-pd-body]').innerHTML = html;
            $('[data-pd-foot]').textContent = 'Esc cancela · Enter confirma la opción elegida';
            var isAlt = opt === 'alt' && canAlt(it);
            ok.textContent = isAlt ? ALT : VERB;
            ok.classList.toggle('is-alt', isAlt);
            ok.disabled = st.busy || (!isAlt && (delDisabled(it) || !match));
            var ti = $('[data-pd-typed]');
            if (ti) {
                ti.addEventListener('input', function () {
                    st.typed = ti.value;
                    var m = st.typed.trim() === it.confirm;
                    var h = $('[data-pd-hint]');
                    h.textContent = m ? 'Coincide' : 'Escribe exactamente «' + it.confirm + '»';
                    h.classList.toggle('is-ok', m);
                    ok.disabled = st.busy || !m;
                });
            }
        }

        function pickTarget() {
            var it = one();
            if (!it || !SAP.f4) return;
            SAP.f4.open({
                title: 'Mover negocios a · pipeline de ' + it.channel_label,
                url: C.f4,
                params: { channel: it.channel, exclude: it.id },
                multi: false,
                selected: st.target ? [st.target.id] : [],
                onSelect: function (rows) {
                    var r = rows && rows[0];
                    if (!r) return;
                    st.target = { id: +r.id, label: r.label || r.name };
                    st.opt = 'del';
                    render();
                    var ti = $('[data-pd-typed]'); if (ti) ti.focus();
                }
            });
        }

        function renderLote(ok) {
            var good = st.items.filter(function (i) { return i.can_delete; });
            var bad = st.items.filter(function (i) { return !i.can_delete; });
            var nDeact = bad.filter(function (i) { return st.deact[i.id]; }).length;
            $('[data-pd-title]').textContent = VERB + ' ' + good.length + ' de ' + st.items.length;
            $('[data-pd-sub]').textContent = bad.length ? bad.length + ' no se puede' + (bad.length > 1 ? 'n' : '') + ' eliminar definitivamente; revisa el motivo.' : 'Todos se pueden eliminar definitivamente.';
            $('[data-pd-body]').innerHTML =
                '<div class="pd-lote"><span class="pd-lote__h">SE PUEDEN ELIMINAR · ' + good.length + '</span>' +
                (good.length ? '<ul>' + good.map(function (i) { return '<li class="pd-ok"><span class="pd-ok__m">✓</span><b>' + esc(i.label) + '</b><span class="pd-ok__n">' + esc(i.meta) + '</span></li>'; }).join('') + '</ul>' : '') + '</div>' +
                (bad.length ? '<div class="pd-lote"><span class="pd-lote__h is-bad">NO SE PUEDEN ELIMINAR · ' + bad.length + '</span><ul class="is-bad">' + bad.map(function (i) {
                    var on = !!st.deact[i.id];
                    return '<li class="pd-bad"><span class="pd-bad__m">✕</span><span class="pd-bad__t"><b>' + esc(i.label) + '</b><span>Motivo: ' + esc(i.blockers.map(function (b) { return b.label; }).join(' · ')) + '</span></span>' +
                        (canAlt(i) ? '<button type="button" class="pd-sbtn' + (on ? ' is-on' : '') + '" data-pd-deact="' + i.id + '" aria-pressed="' + on + '">' + (on ? '✓ ' : '') + esc(ALT) + '</button>' : '') + '</li>';
                }).join('') + '</ul></div>' : '') +
                (bad.length ? '<p class="pd-move__note">Para mover sus negocios a otro pipeline, elimínalos de uno en uno (pestaña «Un registro»).</p>' : '');
            $('[data-pd-foot]').textContent = nDeact ? 'Lo que se desactiva se puede deshacer desde la barra de estado.' : 'No se puede deshacer.';
            ok.textContent = VERB + ' ' + good.length;
            ok.classList.remove('is-alt');
            ok.disabled = st.busy || (!C.canDelete && !nDeact) || (good.length === 0 && nDeact === 0);
        }

        back.addEventListener('click', function (e) {
            if (e.target.closest('[data-pd-close]')) { close(); return; }
            var t = e.target.closest('[data-pd-tab]');
            if (t) { st.lote = t.getAttribute('data-pd-tab') === 'lote'; st.opt = ''; st.typed = ''; st.target = null; render(); return; }
            if (e.target.closest('[data-pd-target-clear]')) { st.target = null; st.opt = ''; render(); return; }
            var tg = e.target.closest('[data-pd-target]');
            if (tg && !tg.disabled) { pickTarget(); return; }
            var op = e.target.closest('[data-pd-opt]');
            if (op && !op.disabled) { st.opt = op.getAttribute('data-pd-opt'); render(); var ti = $('[data-pd-typed]'); if (ti) ti.focus(); return; }
            var d = e.target.closest('[data-pd-deact]');
            if (d) { var id = +d.getAttribute('data-pd-deact'); st.deact[id] = !st.deact[id]; render(); return; }
            if (e.target.closest('[data-pd-ok]')) confirm();
        });

        function finish(res) {
            close(true);
            if (o.onDone) o.onDone(res);
        }
        function setActive(list, on) {
            return fetchJson(C.bulk, { method: 'POST', body: { action: on ? 'activate' : 'deactivate', ids: list } }).then(function (r) {
                if (!r.ok) { say(firstError(r.data, 'No se pudo cambiar el estado.'), 'bad'); return null; }
                return r.data;
            });
        }
        function offerUndo(list, text) {
            var undone = false;
            var toast;
            var undo = function () {
                if (undone) return; undone = true;
                if (toast && toast.close) toast.close();
                setActive(list, true).then(function (d) {
                    if (!d) return;
                    say('Se deshizo: ' + text.replace(/\.$/, ''), 'ok');
                    if (o.onDone) o.onDone({ deleted: [], deactivated: [], reactivated: list });
                });
            };
            toast = SAP.toast ? SAP.toast(text, { tone: 'ok', title: 'Hecho', timeout: 6000, action: { label: 'Deshacer', onClick: undo } }) : null;
            say('Hecho: ' + text.replace(/\.$/, '') + ' · Deshacer', 'ok', { actions: [{ label: 'Deshacer', onClick: undo }], timeout: 6000 });
        }

        function confirm() {
            if (st.busy) return;
            if (st.lote) { confirmLote(); return; }
            var it = one();
            if (curOpt() === 'alt' && canAlt(it)) {
                st.busy = true; render();
                setActive([it.id], false).then(function (data) {
                    st.busy = false;
                    if (!data) { render(); return; }
                    var text = '«' + it.label + '»: pipeline desactivado.';
                    finish({ deleted: [], deactivated: [it.id] });
                    offerUndo([it.id], text);
                });
                return;
            }
            if (delDisabled(it)) return;
            if (st.typed.trim() !== it.confirm) { say('Escribe «' + it.confirm + '» para confirmar', 'bad'); return; }
            st.busy = true; render();
            var body = { confirm: st.typed.trim() };
            if (it.needs_target && st.target) body.target_id = st.target.id;
            fetchJson(C.destroy.replace('__ID__', it.id), { method: 'DELETE', body: body }).then(function (r) {
                st.busy = false;
                if (!r.ok) { say(firstError(r.data, 'No se eliminó.'), 'bad'); render(); return; }
                finish({ deleted: [it.id], deactivated: [] });
                if (SAP.toast) SAP.toast(r.data.message, { tone: 'ok', title: 'Eliminado definitivamente', timeout: 6000 });
                say('Eliminado definitivamente: ' + String(r.data.message).replace(/\.$/, ''), 'ok');
            });
        }

        function confirmLote() {
            var del = C.canDelete ? st.items.filter(function (i) { return i.can_delete; }) : [];
            var alt = st.items.filter(function (i) { return !i.can_delete && st.deact[i.id]; }).map(function (i) { return i.id; });
            if (!del.length && !alt.length) return;
            st.busy = true; render();
            var res = { deleted: [], deactivated: [] };
            var chain = Promise.resolve();
            del.forEach(function (i) {
                chain = chain.then(function () {
                    return fetchJson(C.destroy.replace('__ID__', i.id), { method: 'DELETE', body: { confirm: i.confirm } }).then(function (r) {
                        if (r.ok) res.deleted.push(i.id);
                        else say('«' + i.label + '»: ' + firstError(r.data, 'No se eliminó.'), 'bad');
                    });
                });
            });
            chain.then(function () {
                var step2 = alt.length ? setActive(alt, false) : Promise.resolve(null);
                return step2.then(function (data) {
                    st.busy = false;
                    if (data) res.deactivated = alt;
                    finish(res);
                    var text = res.deleted.length + ' de ' + st.items.length + ' pipelines' + (res.deactivated.length ? ' · ' + res.deactivated.length + ' con «' + ALT + '»' : '') + '.';
                    if (data) offerUndo(alt, text);
                    else {
                        if (SAP.toast) SAP.toast(text, { tone: 'ok', title: 'Eliminado definitivamente', timeout: 6000 });
                        say('Eliminado definitivamente: ' + text.replace(/\.$/, ''), 'ok');
                    }
                });
            });
        }

        Promise.all(ids.map(function (id) { return fetchJson(C.deps.replace('__ID__', id)); })).then(function (rs) {
            var items = rs.filter(function (r) { return r.ok && r.data && r.data.id; }).map(function (r) { return r.data; });
            if (!items.length) {
                close(true);
                say((rs[0] && rs[0].data && rs[0].data.message) || 'No se pudieron revisar las dependencias.', 'bad');
                return;
            }
            st.items = items;
            st.loading = false;
            render();
            var f = back.querySelector('[data-pd-typed]') || back.querySelector('[aria-checked="true"]') || back.querySelector('[data-pd-ok]');
            if (f) f.focus();
        });
    }

    window.PipelinesDelete = { open: open };
})();
