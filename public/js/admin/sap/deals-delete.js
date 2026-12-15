/*
 * Eliminar — vista SAP de Negocios (v2). Diálogo del diseño (VentasCRM-deals.dc.html, pantalla
 * «eliminar») con los cambios aprobados: nada bloquea, «Marcar como perdido» es la opción recomendada
 * y preseleccionada, y la otra opción es «Enviar a la papelera» (borrado lógico con «Deshacer»).
 *
 *   DealsV2.openDelete(ids, {onDone})  — uno o varios (pestañas «Un registro» | «En lote (n)»).
 *   DealsV2.openPurge(ids, {onDone})   — Papelera: «Eliminar definitivamente» escribiendo el folio.
 *
 * Depende de sap-shell.js (window.SAP). Configuración: #dealsV2DeleteConfig (partial delete-dialog).
 */
(function () {
    'use strict';
    // Los parciales se dibujan antes que <x-sap.page>, así que este script puede cargar antes que sap-shell.js:
    // si SAP aún no existe, se arranca cuando termina de cargar la página.
    function boot() {
        window.DealsV2 = window.DealsV2 || {};
        if (window.DealsV2.openDelete && window.DealsV2.openPurge) return;

        var cfgEl = document.getElementById('dealsV2DeleteConfig');
        if (!cfgEl || !window.SAP || !SAP.dialog) return;

        var cfg = {
            deps: cfgEl.getAttribute('data-dependencies-url'),
            destroy: cfgEl.getAttribute('data-destroy-url'),
            undo: cfgEl.getAttribute('data-undo-url'),
            purge: cfgEl.getAttribute('data-purge-url'),
            trash: cfgEl.getAttribute('data-trash-url'),
            days: parseInt(cfgEl.getAttribute('data-days') || '30', 10),
            canDelete: cfgEl.getAttribute('data-can-delete') === '1',
            canEdit: cfgEl.getAttribute('data-can-edit') === '1'
        };
        var esc = SAP.util.esc;
        var el = SAP.util.el;
        var CONFIRM_MANY = 'ELIMINAR';

        // Trazos del diseño.
        var I = {
            trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
            x: 'M18 6 6 18M6 6l12 12',
            doc: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
            warn: 'm21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3ZM12 9v4M12 17h.01'
        };
        var TONE = { open: 'info', won: 'ok', lost: 'bad' };

        function svg(d, size, sw) {
            return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) +
                '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
        }
        function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
        function depsUrl(ids, purge) {
            return cfg.deps + '?' + ids.map(function (id) { return 'ids[]=' + encodeURIComponent(id); }).join('&') + (purge ? '&papelera=1' : '');
        }
        function done(o, kind, ids) {
            SAP.util.emit('deals-v2:changed', { kind: kind, ids: ids });
            if (o && typeof o.onDone === 'function') o.onDone({ kind: kind, ids: ids });
        }

        /** Cabecera del diseño sobre el diálogo genérico: ícono rojo, título + subtítulo, pestañas y ✕. */
        function dress(h) {
            var head = h.el.querySelector('.sap-dialog__head');
            var title = h.el.querySelector('.sap-dialog__title');
            var ico = el('span', { class: 'dv2-del__ico' });
            ico.innerHTML = svg(I.trash, 18);
            head.insertBefore(ico, head.firstChild);
            var wrap = el('div', { class: 'dv2-del__titles' });
            head.insertBefore(wrap, title);
            wrap.appendChild(title);
            var sub = el('span', { class: 'dv2-del__sub' });
            wrap.appendChild(sub);
            var tabs = el('div', { class: 'dv2-del__tabs', role: 'tablist', 'aria-label': 'Caso' });
            tabs.hidden = true;
            var x = h.el.querySelector('.sap-dialog__x');
            head.insertBefore(tabs, x);
            x.innerHTML = svg(I.x, 18);
            x.setAttribute('aria-label', 'Cerrar sin eliminar');
            var left = h.el.querySelector('.sap-dialog__foot-left');
            var foot = el('span', { class: 'dv2-del__foot' });
            left.appendChild(foot);
            return { title: title, sub: sub, tabs: tabs, foot: foot };
        }

        function depItem(d) {
            var go = (d.links || []).filter(function (l) { return l.url; })[0];
            return '<li class="dv2-del__dep">' +
                '<span class="dv2-del__depico">' + svg(I.warn, 15) + '</span>' +
                '<div class="dv2-del__depbody">' +
                '<div class="dv2-del__deptop"><b>' + esc(d.label) + '</b><span class="dv2-del__kind">Aviso</span>' +
                (go ? '<a class="dv2-del__go" href="' + esc(go.url) + '" target="_blank" rel="noopener">Ver →</a>' : '') + '</div>' +
                '<span class="dv2-del__effect">' + esc(d.effect || 'No impide; se conserva como está.') + '</span>' +
                '</div></li>';
        }
        function depsSection(deal) {
            var n = deal.warnings.length;
            var head = '<div class="dv2-del__sechead"><span class="dv2-del__sect">Dónde se usa</span><span class="dv2-del__secsum">' +
                (n ? '0 bloquean · ' + plural(n, 'aviso', 'avisos') : 'Sin dependencias') + '</span></div>';
            if (!n) return '<div class="dv2-del__sec">' + head + '<div class="dv2-del__none">No tiene dependencias: no aparece en otros documentos.</div></div>';
            return '<div class="dv2-del__sec">' + head + '<ul class="dv2-del__deps">' + deal.warnings.map(depItem).join('') + '</ul></div>';
        }
        function card(deal) {
            return '<div class="dv2-del__card">' +
                '<span class="dv2-del__thumb" aria-hidden="true">' + svg(I.doc, 20, 1.6) + '</span>' +
                '<div class="dv2-del__cardbody"><div class="dv2-del__cardtop"><b>' + esc(deal.label) + '</b>' +
                '<span class="dv2-del__st dv2-del__st--' + (TONE[deal.status] || 'info') + '"><span></span>' + esc(deal.status_label) + '</span></div>' +
                '<span class="dv2-del__meta">' + esc(deal.meta) + '</span></div></div>';
        }
        function loteList(deals, head) {
            return '<div class="dv2-del__grp"><span class="dv2-del__grph">' + esc(head) + ' · ' + deals.length + '</span><ul class="dv2-del__list">' +
                deals.map(function (d) {
                    var note = [d.meta, d.warnings.length ? plural(d.warnings.length, 'aviso', 'avisos') : ''].filter(Boolean).join(' · ');
                    return '<li><span class="dv2-del__tick">✓</span><b>' + esc(d.label) + '</b><span>' + esc(note) + '</span></li>';
                }).join('') + '</ul></div>';
        }
        function radio(id, checked, disabled, title, text, extra, why) {
            return '<button type="button" role="radio" class="dv2-del__opt" data-opt="' + id + '" aria-checked="' + (checked ? 'true' : 'false') + '"' + (disabled ? ' disabled' : '') + '>' +
                '<span class="dv2-del__dot" aria-hidden="true"><span></span></span>' +
                '<span class="dv2-del__optbody"><span class="dv2-del__opttop"><b>' + esc(title) + '</b>' + (extra || '') + '</span>' +
                '<span class="dv2-del__opttext">' + esc(text) + '</span>' + (why || '') + '</span></button>';
        }

        function shell(title) {
            var h = SAP.dialog.open({
                title: title, className: 'dv2-del', layer: 'dialog',
                content: '<div class="dv2-del__loading">Revisando dónde se usa…</div>',
                buttons: [
                    { id: 'cancel', label: 'Cancelar' },
                    { id: 'ok', label: 'Enviar a la papelera', disabled: true, onClick: function () { return false; } }
                ],
                onClose: function (reason) { if (h && !h.__acted) SAP.status('No se eliminó nada', 'info'); }
            });
            h.el.setAttribute('role', 'alertdialog');
            h.parts = dress(h);
            h.buttons.ok.className = 'sap-btn dv2-del__ok dv2-del__ok--del';
            return h;
        }

        // ══════════════ Enviar a la papelera ══════════════

        function openDelete(ids, o) {
            o = o || {};
            ids = (ids || []).map(Number).filter(Boolean);
            if (!ids.length) { SAP.status('Eliminar: selecciona uno o más negocios', 'warn'); return; }
            if (!cfg.canDelete) { SAP.status('Tu rol no puede eliminar negocios', 'bad'); return; }

            var h = shell(ids.length === 1 ? '¿Eliminar?' : 'Eliminar ' + ids.length + ' de ' + ids.length);
            var st = { all: [], view: [], opt: 'alt' };
            var ok = h.buttons.ok;

            SAP.fetchJson(depsUrl(ids)).then(function (r) {
                if (!r.ok || !r.data) {
                    h.body.innerHTML = '<div class="dv2-del__error">' + esc((r.data && r.data.message) || 'No se pudo revisar dónde se usa.') + '</div>';
                    return;
                }
                st.all = r.data.deals || [];
                if (!st.all.length) { h.body.innerHTML = '<div class="dv2-del__error">Ya no existe: alguien más lo eliminó.</div>'; return; }
                st.view = st.all.slice();
                st.opt = openOnes().length ? 'alt' : 'del';
                render();
            });

            function openOnes() { return st.view.filter(function (d) { return d.status === 'open'; }); }

            function render() {
                var lote = st.view.length > 1;
                var p = h.parts;
                // Pestañas «Un registro» | «En lote (n)» solo si se abrió con varios.
                p.tabs.hidden = st.all.length < 2;
                p.tabs.innerHTML = st.all.length < 2 ? '' :
                    '<button type="button" role="tab" class="dv2-del__tab" data-case="one" aria-selected="' + (!lote) + '">Un registro</button>' +
                    '<button type="button" role="tab" class="dv2-del__tab" data-case="lote" aria-selected="' + lote + '">En lote (' + st.all.length + ')</button>';

                var alts = openOnes();
                if (!alts.length && st.opt === 'alt') st.opt = 'del';
                var altText = 'Conserva el registro, sus documentos y su historial. Se revierte cuando quieras.';
                var altWhy = !alts.length ? '<span class="dv2-del__why">' + (lote ? 'Ya están cerrados (ganados o perdidos).' : 'Ya está cerrado (' + st.view[0].status_label.toLowerCase() + ').') + '</span>' : '';
                var opts = '<div class="dv2-del__opts" role="radiogroup" aria-label="Qué hacer con el registro">' +
                    '<span class="dv2-del__sect">¿Qué quieres hacer?</span>' +
                    radio('alt', st.opt === 'alt', !alts.length, 'Marcar como perdido', lote && alts.length < st.view.length
                        ? altText + ' Aplica a ' + plural(alts.length, 'negocio abierto', 'negocios abiertos') + '.' : altText,
                        '<span class="dv2-del__rec">Recomendado</span>', altWhy) +
                    radio('del', st.opt === 'del', false, 'Enviar a la papelera', 'Va a la papelera ' + cfg.days + ' días; se puede restaurar desde ahí.') +
                    '</div>';

                if (!lote) {
                    var d = st.view[0];
                    p.title.textContent = '¿Eliminar «' + d.label + '»?';
                    p.sub.textContent = 'Antes de confirmar, el sistema revisó dónde se usa.';
                    p.foot.textContent = 'Esc cancela · Enter confirma la opción elegida';
                    h.body.innerHTML = card(d) + depsSection(d) + opts;
                } else {
                    p.title.textContent = 'Eliminar ' + st.view.length + ' de ' + st.view.length;
                    p.sub.textContent = 'Todos se pueden eliminar.';
                    p.foot.textContent = 'Se puede deshacer desde la barra de estado.';
                    h.body.innerHTML = loteList(st.view, 'SE PUEDEN ELIMINAR') + opts;
                }
                ok.disabled = false;
                if (st.opt === 'alt') {
                    ok.textContent = 'Marcar como perdido';
                    ok.className = 'sap-btn dv2-del__ok dv2-del__ok--alt';
                } else {
                    ok.textContent = lote ? 'Enviar a la papelera ' + st.view.length : 'Enviar a la papelera';
                    ok.className = 'sap-btn dv2-del__ok dv2-del__ok--del';
                }
            }

            h.parts.tabs.addEventListener('click', function (e) {
                var b = e.target.closest('[data-case]');
                if (!b) return;
                st.view = b.getAttribute('data-case') === 'one' ? st.all.slice(0, 1) : st.all.slice();
                st.opt = openOnes().length ? 'alt' : 'del';
                render();
            });
            h.body.addEventListener('click', function (e) {
                var b = e.target.closest('[data-opt]');
                if (!b || b.disabled) return;
                st.opt = b.getAttribute('data-opt');
                render();
                var again = h.body.querySelector('[data-opt="' + st.opt + '"]');
                if (again) again.focus();
            });
            h.el.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' || e.defaultPrevented) return;
                var t = e.target;
                if (t && (t.tagName === 'A' || t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || (t.tagName === 'BUTTON' && t !== ok && !t.hasAttribute('data-opt')))) return;
                if (ok.disabled) return;
                e.preventDefault();
                ok.click();
            });

            ok.onclick = function () {
                if (ok.disabled || !st.view.length) return;
                var viewIds = st.view.map(function (d) { return d.id; });
                if (st.opt === 'alt') {
                    var lostIds = openOnes().map(function (d) { return d.id; });
                    h.__acted = true;
                    h.close('alt');
                    if (window.DealsV2 && typeof window.DealsV2.openClose === 'function') {
                        window.DealsV2.openClose('lost', lostIds, { onDone: function (res) { done(o, 'lost', (res && res.ids) || lostIds); } });
                    } else {
                        SAP.status('«Marcar como perdido» no está disponible en esta pantalla; ábrelo desde Negocios', 'warn');
                    }
                    return;
                }
                ok.disabled = true;
                SAP.fetchJson(cfg.destroy, { method: 'POST', body: { ids: viewIds } }).then(function (r) {
                    if (!r.ok) {
                        ok.disabled = false;
                        SAP.status((r.data && r.data.message) || 'No se pudo eliminar.', 'bad');
                        return;
                    }
                    h.__acted = true;
                    h.close('done');
                    var gone = r.data.ids || viewIds;
                    announceDeleted(r.data.message, gone, o);
                    done(o, 'deleted', gone);
                });
            };
        }

        function announceDeleted(message, ids, o) {
            var undo = function () { undoDelete(ids, o); };
            var actions = [{ label: 'Deshacer', onClick: undo }];
            if (cfg.trash) actions.push({ label: 'Ver papelera', onClick: function () { window.location.href = cfg.trash; } });
            SAP.status(message + ' · Deshacer', 'ok', { actions: actions });
            if (SAP.toast) SAP.toast(message, { tone: 'ok', title: 'Eliminado', timeout: 6000, action: { label: 'Deshacer', onClick: undo } });
        }

        function undoDelete(ids, o) {
            SAP.fetchJson(cfg.undo, { method: 'POST', body: { ids: ids } }).then(function (r) {
                if (!r.ok) { SAP.status((r.data && r.data.message) || 'Ya no se puede deshacer.', 'bad'); return; }
                SAP.status('Se restauraron de la papelera', 'ok');
                done(o, 'restored', r.data.ids || ids);
            });
        }

        // ══════════════ Eliminar definitivamente (Papelera) ══════════════

        function openPurge(ids, o) {
            o = o || {};
            ids = (ids || []).map(Number).filter(Boolean);
            if (!ids.length) return;
            if (!cfg.canDelete) { SAP.status('Tu rol no puede eliminar negocios', 'bad'); return; }

            var h = shell('¿Eliminar definitivamente?');
            var ok = h.buttons.ok;
            ok.textContent = 'Eliminar definitivamente';
            var deals = [];
            var expected = '';

            SAP.fetchJson(depsUrl(ids, true)).then(function (r) {
                if (!r.ok || !r.data) {
                    h.body.innerHTML = '<div class="dv2-del__error">' + esc((r.data && r.data.message) || 'No se pudo revisar dónde se usa.') + '</div>';
                    return;
                }
                deals = r.data.deals || [];
                if (!deals.length) { h.body.innerHTML = '<div class="dv2-del__error">Ya no está en la papelera.</div>'; return; }
                var one = deals.length === 1;
                expected = one ? deals[0].folio : CONFIRM_MANY;
                var p = h.parts;
                p.title.textContent = one ? '¿Eliminar definitivamente «' + deals[0].label + '»?' : 'Eliminar definitivamente ' + deals.length + ' de ' + deals.length;
                p.sub.textContent = 'Antes de confirmar, el sistema revisó dónde se usa.';
                p.foot.textContent = 'No se puede deshacer.';
                var typeBox = '<label class="dv2-del__type"><span>Escribe «' + esc(expected) + '» para confirmar</span>' +
                    '<input type="text" autocomplete="off" spellcheck="false" autofocus aria-label="Escribe ' + esc(expected) + ' para confirmar">' +
                    '<span class="dv2-del__typehint">Escribe exactamente «' + esc(expected) + '»</span></label>';
                var opt = '<div class="dv2-del__opts" role="radiogroup" aria-label="Qué hacer con el registro"><span class="dv2-del__sect">¿Qué quieres hacer?</span>' +
                    radio('del', true, false, 'Eliminar definitivamente', 'No se puede deshacer. El historial conserva solo el registro de que existió.') + '</div>';
                h.body.innerHTML = (one ? card(deals[0]) + depsSection(deals[0]) : loteList(deals, 'SE PUEDEN ELIMINAR') +
                    deals.filter(function (d) { return d.warnings.length; }).map(function (d) { return '<div class="dv2-del__sec"><span class="dv2-del__sect">' + esc(d.label) + '</span><ul class="dv2-del__deps">' + d.warnings.map(depItem).join('') + '</ul></div>'; }).join('')) +
                    opt + typeBox;
                var input = h.body.querySelector('.dv2-del__type input');
                var hint = h.body.querySelector('.dv2-del__typehint');
                var match = function () { return input.value.trim().toUpperCase() === expected.toUpperCase(); };
                input.addEventListener('input', function () {
                    var m = match();
                    ok.disabled = !m;
                    input.classList.toggle('is-match', m);
                    hint.classList.toggle('is-match', m);
                    hint.textContent = m ? 'Coincide' : 'Escribe exactamente «' + expected + '»';
                });
                input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && match()) { e.preventDefault(); ok.click(); } });
                setTimeout(function () { try { input.focus(); } catch (e) {} }, 0);
            });

            ok.onclick = function () {
                var input = h.body.querySelector('.dv2-del__type input');
                if (ok.disabled || !input) return;
                ok.disabled = true;
                SAP.fetchJson(cfg.purge, { method: 'POST', body: { ids: deals.map(function (d) { return d.id; }), confirm: input.value.trim() } }).then(function (r) {
                    if (!r.ok) {
                        ok.disabled = false;
                        SAP.status((r.data && r.data.message) || 'No se pudo eliminar.', 'bad');
                        return;
                    }
                    h.__acted = true;
                    h.close('done');
                    SAP.status(r.data.message, 'warn');
                    done(o, 'purged', (r.data.deleted || []).map(function (d) { return d.id; }));
                });
            };
        }

        window.DealsV2.openDelete = openDelete;
        window.DealsV2.openPurge = openPurge;
    }
    if (window.SAP || document.readyState !== 'loading') boot(); else document.addEventListener('DOMContentLoaded', boot);
})();
