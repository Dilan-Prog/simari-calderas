/*
 * Cotizaciones v2 — «Eliminar» (VentasCRM-quotes, screen = eliminar). Una cotización nunca se borra:
 * se revisa «Dónde se usa» (DeleteController::check) y se elige «Marcar como vencida» (recomendada,
 * preseleccionada) o «Cancelar cotización» (= estatus Rechazada). Las aceptadas con pedido quedan
 * bloqueadas. Al confirmar (DeleteController::apply) sale un aviso «Deshacer» de 6 s y el mismo enlace
 * en la barra de estado (DeleteController::undo regresa cada una a su estatus anterior).
 * Escucha la acción `delete` de la barra SAP; usa la selección de la hoja (SAP.selection).
 * Configuración: data-config de [data-quotes-list] (urls.deleteCheck/deleteApply/deleteUndo, perms.delete).
 */
(function () {
    'use strict';
    if (window.QUOTES_DELETE) return;

    var root = document.querySelector('[data-quotes-list]');
    if (!root || !window.SAP || !SAP.dialog) return;
    var cfg = JSON.parse(root.getAttribute('data-config'));
    var urls = cfg.urls || {};
    var canDelete = !!(cfg.perms && cfg.perms['delete']);
    var UNDO_MS = 6000;
    var busy = false;

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    var money2 = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function money(v, cur) { return (cur && cur !== 'MXN' ? 'US$ ' : '$') + money2.format(+v || 0); }
    function svg(d, size, sw) {
        return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) +
            '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    }
    var I = {
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        x: 'M18 6 6 18M6 6l12 12',
        doc: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        warn: 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        bad: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        ok: 'M20 6 9 17l-5-5'
    };
    var OPT = {
        expired: { n: 'Marcar como vencida', desc: 'Conserva el registro, sus documentos y su historial. Se revierte cuando quieras.', tone: 'alt', done: 'Hecho' },
        rejected: { n: 'Cancelar cotización', desc: 'Los documentos no se borran: queda con estatus «Rechazada» y conserva su folio y su historial.', tone: 'del', done: 'Cancelado' }
    };

    function meta(q) {
        return [q.guest_name, q.company, money(q.total, q.currency)].filter(Boolean).join(' · ');
    }
    function chip(q) {
        return '<span class="ql-chip ql-chip--' + esc(q.status_tone || 'neu') + '"><span class="ql-chip__dot"></span>' + esc(q.status_label || q.status) + '</span>';
    }

    /** Cabecera del diseño sobre el diálogo genérico: ícono, título, subtítulo, ✕ «Cerrar sin eliminar» y nota del pie. */
    function dress(h, o) {
        var head = h.el.querySelector('.sap-dialog__head');
        var title = h.el.querySelector('.sap-dialog__title');
        if (head && title && !head.querySelector('.qd__ico')) {
            var ico = document.createElement('span');
            ico.className = 'qd__ico';
            ico.innerHTML = svg(I.trash, 18);
            head.insertBefore(ico, head.firstChild);
            var wrap = document.createElement('div');
            wrap.className = 'qd__titles';
            head.insertBefore(wrap, title);
            wrap.appendChild(title);
            var sub = document.createElement('span');
            sub.className = 'qd__sub';
            wrap.appendChild(sub);
            var x = h.el.querySelector('.sap-dialog__x');
            if (x) { x.innerHTML = svg(I.x, 18); x.setAttribute('aria-label', 'Cerrar sin eliminar'); }
            var left = h.el.querySelector('.sap-dialog__foot-left');
            if (left) { var f = document.createElement('span'); f.className = 'qd__foot'; left.appendChild(f); }
        }
        if (o.title != null) title.textContent = o.title;
        if (o.sub != null) h.el.querySelector('.qd__sub').textContent = o.sub;
        if (o.foot != null) { var ft = h.el.querySelector('.qd__foot'); if (ft) ft.textContent = o.foot; }
    }
    function setOk(btn, label, tone) {
        btn.textContent = label;
        btn.disabled = tone === 'off';
        btn.className = 'sap-btn qd__ok qd__ok--' + tone;
    }

    // ── «Dónde se usa» ────────────────────────────────────────────────────
    function depItem(kind, d) {
        var block = kind === 'block';
        return '<li class="qd__dep qd__dep--' + kind + '">' +
            '<span class="qd__depico">' + svg(block ? I.bad : I.warn, 15) + '</span>' +
            '<div class="qd__depbody"><div class="qd__deptop"><b>' + esc(d.title) + '</b><span class="qd__kind">' + (block ? 'Bloquea' : 'Aviso') + '</span>' +
            (d.url ? '<a class="qd__link" href="' + esc(d.url) + '" target="_blank" rel="noopener">Ver →</a>' : '') + '</div>' +
            '<span class="qd__effect">' + esc(d.detail || (block ? 'Impide cancelar hasta resolverlo.' : 'No impide; se conserva como está.')) + '</span></div></li>';
    }
    function depsSection(q) {
        var nb = q.blocks.length, nw = q.warnings.length;
        var sum = nb || nw ? nb + (nb === 1 ? ' bloquea' : ' bloquean') + ' · ' + nw + (nw === 1 ? ' aviso' : ' avisos') : 'Sin dependencias';
        var head = '<div class="qd__sechead"><span class="qd__sect">Dónde se usa</span><span class="qd__secsum">' + sum + '</span></div>';
        if (!nb && !nw) return '<div class="qd__sec">' + head + '<div class="qd__none">No tiene dependencias: no aparece en otros documentos.</div></div>';
        return '<div class="qd__sec">' + head + '<ul class="qd__deps">' + q.blocks.map(function (d) { return depItem('block', d); }).join('') +
            q.warnings.map(function (d) { return depItem('warn', d); }).join('') + '</ul></div>';
    }

    /** Radios «¿Qué quieres hacer?». disabled: {expired: motivo|null, rejected: motivo|null}. */
    function optsHtml(disabled) {
        return '<div class="qd__opts" role="radiogroup" aria-label="Qué hacer con la cotización">' +
            '<span class="qd__sect">¿Qué quieres hacer?</span>' +
            ['expired', 'rejected'].map(function (k) {
                var o = OPT[k], why = disabled[k];
                return '<button type="button" class="qd__opt qd__opt--' + o.tone + '" role="radio" aria-checked="false" data-opt="' + k + '"' + (why ? ' disabled' : '') + '>' +
                    '<span class="qd__dot" aria-hidden="true"><span></span></span>' +
                    '<span class="qd__optbody"><span class="qd__opttop"><b>' + esc(o.n) + '</b>' + (k === 'expired' ? '<span class="qd__rec">Recomendado</span>' : '') + '</span>' +
                    '<span class="qd__opttext">' + esc(o.desc) + '</span>' + (why ? '<span class="qd__why">' + esc(why) + '</span>' : '') + '</span></button>';
            }).join('') + '</div>';
    }
    function wireOpts(body, h, initial, okLabel) {
        var choice = initial;
        function sync() {
            body.querySelectorAll('.qd__opt').forEach(function (b) {
                var on = b.getAttribute('data-opt') === choice;
                b.setAttribute('aria-checked', on ? 'true' : 'false');
                b.classList.toggle('is-checked', on);
            });
            if (!choice) setOk(h.buttons.ok, 'Nada que hacer', 'off');
            else setOk(h.buttons.ok, okLabel(choice), OPT[choice].tone);
        }
        body.querySelectorAll('.qd__opt').forEach(function (b) {
            b.addEventListener('click', function () { if (!b.disabled) { choice = b.getAttribute('data-opt'); sync(); } });
        });
        // Flechas dentro del grupo de radios.
        body.addEventListener('keydown', function (e) {
            if (!e.target.classList.contains('qd__opt') || (e.key !== 'ArrowDown' && e.key !== 'ArrowUp')) return;
            var all = Array.prototype.slice.call(body.querySelectorAll('.qd__opt:not([disabled])'));
            var i = all.indexOf(e.target);
            var n = all[(i + (e.key === 'ArrowDown' ? 1 : all.length - 1)) % all.length];
            if (n) { e.preventDefault(); n.focus(); n.click(); }
        });
        sync();
        return function () { return choice; };
    }

    // ── Un registro ───────────────────────────────────────────────────────
    function openSingle(q, h) {
        var blockedWhy = q.blocked ? 'No se puede cancelar: ' + q.blocks.map(function (b) { return b.title; }).join(' · ') + '. Resuélvelo primero.' : null;
        var dis = {
            expired: blockedWhy || (q.status === 'expired' ? 'Ya está vencida.' : null),
            rejected: blockedWhy || (q.status === 'rejected' ? 'Ya está cancelada (Rechazada).' : null)
        };
        dress(h, { title: '¿Cancelar «' + q.quote_number + '»?', sub: 'Antes de confirmar, el sistema revisó dónde se usa.', foot: 'Esc cancela · Enter confirma la opción elegida' });
        var body = document.createElement('div');
        body.className = 'qd';
        body.innerHTML =
            '<div class="qd__card"><span class="qd__thumb" aria-hidden="true">' + svg(I.doc, 20, 1.6) + '</span>' +
            '<div class="qd__cardbody"><div class="qd__cardtop"><b class="qd__mono">' + esc(q.quote_number) + '</b>' + chip(q) + '</div>' +
            '<span class="qd__meta">' + esc(meta(q)) + '</span></div></div>' +
            depsSection(q) + optsHtml(dis);
        h.body.innerHTML = '';
        h.body.appendChild(body);
        var initial = !dis.expired ? 'expired' : (!dis.rejected ? 'rejected' : null);
        var get = wireOpts(body, h, initial, function (c) { return OPT[c].n; });
        h.run = function () { var c = get(); return c ? apply([q.id], c) : false; };
    }

    // ── En lote ───────────────────────────────────────────────────────────
    function openBatch(items, h) {
        var ok = items.filter(function (q) { return !q.blocked; });
        var bad = items.filter(function (q) { return q.blocked; });
        dress(h, {
            title: 'Cancelar ' + ok.length + ' de ' + items.length,
            sub: bad.length ? bad.length + (bad.length === 1 ? ' no se puede cancelar' : ' no se pueden cancelar') + '; revisa el motivo.' : 'Todas se pueden cancelar.',
            foot: 'Se puede deshacer desde la barra de estado.'
        });
        var body = document.createElement('div');
        body.className = 'qd qd--lote';
        var html = '';
        if (ok.length) {
            html += '<div class="qd__grp"><span class="qd__grph qd__grph--ok">' + svg(I.ok, 14, 2.4) + 'SE PUEDEN ELIMINAR · ' + ok.length + '</span>' +
                '<ul class="qd__list">' + ok.map(function (q) {
                    var extra = q.warnings.length > 1 ? ' · ' + (q.warnings.length - 1) + ' aviso(s): ' + q.warnings.slice(1).map(function (w) { return w.title; }).join(' · ') : '';
                    return '<li><span class="qd__mark qd__mark--ok" aria-hidden="true">✓</span><span class="qd__pbody"><span class="qd__ptop"><b class="qd__mono">' + esc(q.quote_number) + '</b>' + chip(q) + '</span>' +
                        '<span class="qd__note' + (extra ? ' is-warn' : '') + '">' + esc(meta(q) + extra) + '</span></span></li>';
                }).join('') + '</ul></div>';
        }
        if (bad.length) {
            html += '<div class="qd__grp"><span class="qd__grph qd__grph--bad">' + svg(I.bad, 14, 2.4) + 'NO SE PUEDEN ELIMINAR · ' + bad.length + '</span>' +
                '<ul class="qd__list qd__list--bad">' + bad.map(function (q) {
                    var link = q.blocks.filter(function (b) { return b.url; })[0];
                    return '<li><span class="qd__mark qd__mark--bad" aria-hidden="true">✕</span><span class="qd__pbody"><span class="qd__ptop"><b class="qd__mono">' + esc(q.quote_number) + '</b>' + chip(q) + '</span>' +
                        '<span class="qd__pwhy">Motivo: ' + esc(q.blocks.map(function (b) { return b.title; }).join(' · ')) + '</span>' +
                        '<span class="qd__note">' + esc(q.blocks[0] && q.blocks[0].detail ? q.blocks[0].detail : '') + (link ? ' <a class="qd__link" href="' + esc(link.url) + '" target="_blank" rel="noopener">Ver →</a>' : '') + '</span></span></li>';
                }).join('') + '</ul></div>';
        }
        var none = !ok.length;
        html += optsHtml({ expired: none ? 'Ninguna se puede cambiar.' : null, rejected: none ? 'Ninguna se puede cambiar.' : null });
        body.innerHTML = html;
        h.body.innerHTML = '';
        h.body.appendChild(body);
        var get = wireOpts(body, h, none ? null : 'expired', function (c) { return OPT[c].n + ' ' + ok.length; });
        h.run = function () { var c = get(); return c && ok.length ? apply(ok.map(function (q) { return q.id; }), c) : false; };
    }

    // ── Llamadas ──────────────────────────────────────────────────────────
    function reload() { if (window.SAP_LIST && window.SAP_LIST.reload) window.SAP_LIST.reload(); }

    function apply(ids, mode) {
        return SAP.fetchJson(urls.deleteApply, { method: 'POST', body: { ids: ids, mode: mode } }).then(function (r) {
            if (!r.ok || !r.data) {
                SAP.status((r.data && r.data.message) || 'No se pudo aplicar el cambio.', 'bad');
                return false;
            }
            var d = r.data;
            var updated = d.updated || [];
            var skipped = d.skipped || [];
            var msg = updated.length ? d.message : 'No se cambió ninguna cotización.';
            if (skipped.length) msg += ' Omitidas: ' + skipped.map(function (s) { return s.quote_number + ' (' + s.reason + ')'; }).join(', ') + '.';
            var tone = updated.length ? (skipped.length ? 'warn' : 'ok') : 'warn';
            var undo = updated.length ? function () { doUndo(updated); } : null;
            if (updated.length) {
                SAP.toast(msg, { title: OPT[mode].done, tone: tone, timeout: UNDO_MS, action: { label: 'Deshacer', onClick: undo } });
                SAP.status(OPT[mode].done + ': ' + msg.replace(/\.$/, ''), tone, { actions: [{ label: 'Deshacer', onClick: undo }] });
            } else {
                SAP.status(msg, tone);
            }
            reload();
            return true;
        }).catch(function () {
            SAP.status('No se pudo aplicar el cambio: revisa tu conexión.', 'bad');
            return false;
        });
    }

    var undoing = false;
    function doUndo(updated) {
        if (undoing) return;
        undoing = true;
        var payload = updated.map(function (u) {
            var o = { id: u.id, previous_status: u.previous_status };
            if (u.previous_rejected_at) o.previous_rejected_at = u.previous_rejected_at;
            return o;
        });
        SAP.fetchJson(urls.deleteUndo, { method: 'POST', body: { undo: payload } }).then(function (r) {
            undoing = false;
            SAP.status((r.data && r.data.message) || (r.ok ? 'Se deshizo.' : 'No se pudo deshacer.'), r.ok ? 'ok' : 'warn');
            if (r.ok) reload();
        }, function () { undoing = false; SAP.status('No se pudo deshacer: revisa tu conexión.', 'bad'); });
    }

    // ── Entrada ───────────────────────────────────────────────────────────
    function open(forceIds) {
        if (busy) return;
        if (!canDelete) { SAP.status('Tu rol no puede eliminar cotizaciones.', 'warn'); return; }
        var ids = (forceIds && forceIds.length) ? forceIds : ((SAP.selection && SAP.selection.get()) || []);
        if (!ids.length && window.SAP_LIST) ids = window.SAP_LIST.selectedIds();
        if (!ids.length) { SAP.status('Elige al menos una cotización para eliminar.', 'warn'); return; }
        busy = true;
        var single = ids.length === 1;
        var h = SAP.dialog.open({
            title: single ? 'Eliminar cotización' : 'Eliminar ' + ids.length + ' cotizaciones',
            content: '<div class="qd__loading">Revisando dónde se usa…</div>',
            width: single ? 660 : 700,
            className: 'sap-dialog--qdel' + (single ? '' : ' sap-dialog--qdel-lote'),
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: 'Continuar', primary: true, disabled: true, onClick: function (hh) { return hh.run ? hh.run() : false; } }
            ],
            onClose: function () { busy = false; }
        });
        h.el.setAttribute('role', 'alertdialog');
        dress(h, { sub: '', foot: single ? 'Esc cancela · Enter confirma la opción elegida' : 'Se puede deshacer desde la barra de estado.' });
        setOk(h.buttons.ok, 'Continuar', 'off');
        h.el.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.defaultPrevented) return;
            var t = e.target;
            if (t === h.buttons.cancel || t === h.buttons.ok || (t.closest && t.closest('a, .sap-dialog__x'))) return;
            e.preventDefault();
            if (!h.buttons.ok.disabled) h.buttons.ok.click();
        });

        SAP.fetchJson(urls.deleteCheck, { method: 'POST', body: { ids: ids } }).then(function (r) {
            if (!r.ok || !r.data) {
                h.body.innerHTML = '<div class="qd__loading">' + esc((r.data && r.data.message) || 'No se pudo revisar dónde se usa.') + '</div>';
                return;
            }
            var items = r.data.items || [];
            if (!items.length) { h.body.innerHTML = '<div class="qd__loading">Las cotizaciones elegidas ya no existen.</div>'; return; }
            if (items.length === 1) openSingle(items[0], h);
            else openBatch(items, h);
        }).catch(function () {
            h.body.innerHTML = '<div class="qd__loading">No se pudo revisar dónde se usa. Intenta de nuevo.</div>';
        });
    }

    document.addEventListener('sap:action', function (e) {
        if (e.detail && e.detail.id === 'delete') open();
    });

    window.QUOTES_DELETE = { open: open };

    // «Eliminar» desde la ficha (Ver / Editar) llega como ?eliminar={id}: abre el diálogo de esa cotización.
    (function () {
        var id = parseInt(new URLSearchParams(window.location.search).get('eliminar'), 10);
        if (!id) return;
        if (window.history && history.replaceState) {
            var u = new URL(window.location.href); u.searchParams.delete('eliminar'); history.replaceState(null, '', u.toString());
        }
        setTimeout(function () { open([id]); }, 0);
    })();
})();
