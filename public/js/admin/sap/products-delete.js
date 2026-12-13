/*
 * Eliminar — vista SAP de Productos (v2). Escucha la acción `delete` de la barra de acciones
 * (listado y Ficha), consulta «Dónde se usa» y ofrece «Desactivar en su lugar» (recomendado, con
 * Deshacer 8 s) o mandar a la papelera los que no tienen bloqueos (fase 6: 30 días, con Deshacer y
 * «Ver papelera»). El borrado definitivo vive en la Papelera (products-trash.js).
 * Depende de sap-shell.js (window.SAP). Configuración: #sapDeleteConfig (partial delete-dialog).
 */
(function () {
    'use strict';
    if (window.SAP_DELETE) return;

    var cfgEl = document.getElementById('sapDeleteConfig');
    if (!cfgEl || !window.SAP || !SAP.dialog) return;

    var cfg = {
        deps: cfgEl.getAttribute('data-dependencies-url'),
        deactivate: cfgEl.getAttribute('data-deactivate-url'),
        reactivate: cfgEl.getAttribute('data-reactivate-url'),
        destroy: cfgEl.getAttribute('data-destroy-url'),
        trashRestore: cfgEl.getAttribute('data-trash-restore-url'),
        trashUrl: cfgEl.getAttribute('data-trash-url'),
        days: parseInt(cfgEl.getAttribute('data-trash-days') || '30', 10),
        index: cfgEl.getAttribute('data-index-url'),
        productId: parseInt(cfgEl.getAttribute('data-product-id') || '0', 10) || null,
        canDelete: cfgEl.getAttribute('data-can-delete') === '1',
        canEdit: cfgEl.getAttribute('data-can-edit') === '1'
    };

    var esc = SAP.util.esc;
    var el = SAP.util.el;
    var busy = false;

    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function money(v) {
        try { return '$' + Number(v || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
        catch (e) { return '$' + Number(v || 0).toFixed(2); }
    }
    function currentIds() {
        if (cfg.productId) return [cfg.productId];
        return (SAP.selection && SAP.selection.get()) || [];
    }
    function depsUrl(ids) {
        return cfg.deps + '?' + ids.map(function (id) { return 'ids[]=' + encodeURIComponent(id); }).join('&');
    }
    function notifyChanged(kind, ids) {
        SAP.util.emit('sap:products-changed', { kind: kind, ids: ids });
        if (window.SAP_LIST && typeof window.SAP_LIST.reload === 'function') window.SAP_LIST.reload();
        if (window.SAP_FICHA && typeof window.SAP_FICHA.reload === 'function' && kind !== 'deleted') window.SAP_FICHA.reload();
    }

    // ── Íconos (mismos trazos que el diseño, ProductoEliminar.dc.html) ────

    var I = {
        trash: 'M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2',
        x: 'M18 6 6 18M6 6l12 12',
        box: 'M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73zM12 22V12M3.3 7l8.7 5 8.7-5',
        order: 'M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4ZM3 6h18M16 10a4 4 0 0 1-8 0',
        quote: 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8',
        coll: 'M12 2 2 7l10 5 10-5-10-5ZM2 17l10 5 10-5M2 12l10 5 10-5',
        ok: 'M20 6 9 17l-5-5',
        bad: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6'
    };
    var DEP_ICON = {
        sales_order: 'order', store_order: 'order', legacy_order: 'order', purchase_order: 'order', production_order: 'order', service: 'order',
        stock: 'box', inventory_movement: 'box', transfer: 'box', stock_count: 'box', own_bom: 'box', bom_component: 'box',
        quote: 'quote', collection: 'coll', cart: 'order'
    };
    function svg(d, size, sw) {
        return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) +
            '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    }

    /** Cabecera y pie del diseño sobre el diálogo genérico: ícono rojo, subtítulo, ✕ y la nota del pie. */
    function dress(handle, o) {
        var head = handle.el.querySelector('.sap-dialog__head');
        var title = handle.el.querySelector('.sap-dialog__title');
        if (head && title && !head.querySelector('.sap-del__ico')) {
            var ico = el('span', { class: 'sap-del__ico' });
            ico.innerHTML = svg(I.trash, 18);
            head.insertBefore(ico, head.firstChild);
            var wrap = el('div', { class: 'sap-del__titles' });
            head.insertBefore(wrap, title);
            wrap.appendChild(title);
            var sub = el('span', { class: 'sap-del__subtitle' });
            sub.hidden = true;
            wrap.appendChild(sub);
        }
        var x = handle.el.querySelector('.sap-dialog__x');
        if (x) { x.innerHTML = svg(I.x, 18); x.setAttribute('aria-label', 'Cerrar sin eliminar'); }
        var left = handle.el.querySelector('.sap-dialog__foot-left');
        if (left && !left.querySelector('.sap-del__foot')) left.appendChild(el('span', { class: 'sap-del__foot' }));
        if (o) {
            if (o.title != null && title) title.textContent = o.title;
            var s = handle.el.querySelector('.sap-del__subtitle');
            if (s && o.subtitle != null) { s.textContent = o.subtitle; s.hidden = !o.subtitle; }
            var f = handle.el.querySelector('.sap-del__foot');
            if (f && o.foot != null) f.textContent = o.foot;
        }
    }
    function setOk(btn, label, tone) {
        btn.textContent = label;
        btn.disabled = tone === 'off';
        btn.className = 'sap-btn sap-del__ok sap-del__ok--' + tone;
    }

    // ── Render de dependencias ────────────────────────────────────────────

    function linksHtml(links) {
        if (!links || !links.length) return '';
        return links.map(function (l) {
            return l.url
                ? '<a class="sap-del__link" href="' + esc(l.url) + '" target="_blank" rel="noopener" title="Abrir ' + esc(l.text) + '">' + esc(l.text) + '</a>'
                : '<span class="sap-del__link is-plain">' + esc(l.text) + '</span>';
        }).join('');
    }
    function depTitle(d) { return d.label + (d.count > 1 ? ' (' + d.count + ')' : ''); }
    function depItem(kind, d) {
        return '<li class="sap-del__dep sap-del__dep--' + kind + '">' +
            '<span class="sap-del__depico">' + svg(I[DEP_ICON[d.type] || 'box'], 15) + '</span>' +
            '<div class="sap-del__depbody">' +
            '<div class="sap-del__deptop"><b>' + esc(depTitle(d)) + '</b><span class="sap-del__kind">' + (kind === 'block' ? 'Bloquea' : 'Aviso') + '</span></div>' +
            '<span class="sap-del__deplinks">' + linksHtml(d.links) + (d.detail ? '<span class="sap-del__detail">' + esc(d.detail) + '</span>' : '') + '</span>' +
            (d.effect ? '<span class="sap-del__effect">' + esc(d.effect) + '</span>' : '') +
            '</div></li>';
    }
    function depsSection(p) {
        var nb = p.blockers.length, nw = p.warnings.length;
        var summary = nb || nw
            ? [nb ? nb + (nb === 1 ? ' bloquea' : ' bloquean') : '', nw ? nw + (nw === 1 ? ' aviso' : ' avisos') : ''].filter(Boolean).join(' · ')
            : 'Sin dependencias';
        var head = '<div class="sap-del__sechead"><span class="sap-del__sect">Dónde se usa</span><span class="sap-del__secsum">' + summary + '</span></div>';
        if (!nb && !nw) return '<div class="sap-del__sec">' + head + '<div class="sap-del__none">No aparece en pedidos, cotizaciones, inventario ni colecciones.</div></div>';
        return '<div class="sap-del__sec">' + head + '<ul class="sap-del__deps">' +
            p.blockers.map(function (d) { return depItem('block', d); }).join('') +
            p.warnings.map(function (d) { return depItem('warn', d); }).join('') + '</ul></div>';
    }
    function filesTxt(p) {
        var files = [];
        if (p.files.images) files.push(plural(p.files.images, 'imagen', 'imágenes'));
        if (p.files.documents) files.push(plural(p.files.documents, 'documento', 'documentos'));
        return files.join(' y ');
    }

    // ── Diálogo de un producto ────────────────────────────────────────────

    function openSingle(p, handle) {
        var hasDeps = p.blockers.length || p.warnings.length;
        var canDeactivate = cfg.canEdit && p.is_active;
        var canDel = cfg.canDelete && p.deletable;
        var choice = (hasDeps || !canDel) && canDeactivate ? 'deactivate' : (canDel ? 'delete' : (canDeactivate ? 'deactivate' : null));
        var files = filesTxt(p);
        var active = p.is_active;

        dress(handle, { title: '¿Eliminar «' + p.name + '»?', foot: 'Esc cancela · Enter confirma la opción elegida' });

        var line = ['SKU <b class="sap-del__mono">' + esc(p.sku) + '</b>'];
        if (p.category) line.push(esc(p.category));
        line.push(money(p.price) + ' MXN');
        line.push(esc(p.stock) + ' pzas. en inventario');
        var meta = [p.created ? 'Creado ' + p.created : '', files || 'Sin imágenes ni documentos'].filter(Boolean).join(' · ');

        var warnExtra = p.warnings.length
            ? p.warnings.map(function (w) { return w.label; }).join(' y ') + ': ' +
              (p.warnings.length === 1 && p.warnings[0].effect ? p.warnings[0].effect.charAt(0).toLowerCase() + p.warnings[0].effect.slice(1) : 'se aplican los avisos de arriba.')
            : '';
        var why = '';
        if (!p.deletable) {
            why = 'No disponible mientras ' + (p.blockers.length === 1 ? 'haya 1 bloqueo' : 'haya ' + p.blockers.length + ' bloqueos') + ': ' +
                p.blockers.map(function (b) { return b.label; }).join(' y ') + '.';
        } else if (!cfg.canDelete) {
            why = 'Tu rol no puede eliminar productos.';
        }

        var body = el('div', { class: 'sap-del' });
        body.innerHTML =
            '<div class="sap-del__card">' +
            '<span class="sap-del__thumb" aria-hidden="true">' + svg(I.box, 22, 1.6).replace(' aria-hidden="true"', '') + '</span>' +
            '<div class="sap-del__cardbody">' +
            '<div class="sap-del__cardtop"><b>' + esc(p.name) + '</b><span class="sap-del__st sap-del__st--' + (active ? 'on' : 'off') + '"><span></span>' + esc(p.status) + '</span></div>' +
            '<span class="sap-del__line">' + line.join(' · ') + '</span>' +
            '<span class="sap-del__meta">' + esc(meta) + '</span>' +
            '</div></div>' +
            depsSection(p) +
            '<div class="sap-del__opts" role="radiogroup" aria-label="Qué hacer con el producto">' +
            '<span class="sap-del__sect">¿Qué quieres hacer?</span>' +
            '<button type="button" class="sap-del__opt" role="radio" data-opt="deactivate"' + (canDeactivate ? '' : ' disabled') + '>' +
            '<span class="sap-del__dot" aria-hidden="true"><span></span></span>' +
            '<span class="sap-del__optbody"><span class="sap-del__opttop"><b>Desactivar en su lugar</b>' + (canDeactivate ? '<span class="sap-del__rec">Recomendado</span>' : '') + '</span>' +
            '<span class="sap-del__opttext">' + (active
                ? 'Deja de verse en la tienda y no se puede agregar a cotizaciones nuevas. Conserva pedidos, inventario, historial y colecciones. Lo reactivas cuando quieras.'
                : 'El producto ya está inactivo.') + '</span></span></button>' +
            '<button type="button" class="sap-del__opt sap-del__opt--del" role="radio" data-opt="delete"' + (canDel ? '' : ' disabled') + '>' +
            '<span class="sap-del__dot" aria-hidden="true"><span></span></span>' +
            '<span class="sap-del__optbody"><b>Eliminar</b>' +
            '<span class="sap-del__opttext">Va a la papelera ' + cfg.days + ' días' + (files ? ' con ' + esc(files) : ' con sus imágenes y documentos') + '; se puede restaurar. ' + esc(warnExtra) + '</span>' +
            (why ? '<span class="sap-del__why">' + esc(why) + '</span>' : '') +
            '</span></button>' +
            '</div>';

        handle.body.innerHTML = '';
        handle.body.appendChild(body);

        var okBtn = handle.buttons.ok;
        function sync() {
            body.querySelectorAll('.sap-del__opt').forEach(function (o) {
                var on = o.getAttribute('data-opt') === choice;
                o.setAttribute('aria-checked', on ? 'true' : 'false');
                o.classList.toggle('is-checked', on);
            });
            if (!choice) setOk(okBtn, 'Nada que hacer', 'off');
            else if (choice === 'delete') setOk(okBtn, 'Eliminar (a la papelera)', 'del');
            else setOk(okBtn, 'Desactivar producto', 'deact');
        }
        body.querySelectorAll('.sap-del__opt').forEach(function (b) {
            b.addEventListener('click', function () { if (!b.disabled) { choice = b.getAttribute('data-opt'); sync(); } });
        });
        sync();

        handle.run = function () {
            if (choice === 'deactivate') return doDeactivate([p.id], handle);
            if (choice === 'delete') return doDestroy([p.id], handle);
            return false;
        };
    }

    // ── Diálogo en lote ───────────────────────────────────────────────────

    function openBatch(list, handle) {
        var free = list.filter(function (p) { return p.deletable; });
        var blocked = list.filter(function (p) { return !p.deletable; });
        var deact = {};

        dress(handle, {
            title: 'Eliminar ' + list.length + ' productos',
            subtitle: free.length + ' se pueden eliminar · ' + blocked.length + ' no, por sus dependencias',
            foot: 'Van a la papelera ' + cfg.days + ' días; puedes restaurarlos.'
        });

        var body = el('div', { class: 'sap-del sap-del--lote' });
        var html = '';
        if (free.length) {
            html += '<div class="sap-del__grp"><span class="sap-del__grph sap-del__grph--ok">' + svg(I.ok, 14, 2.4) + 'SE PUEDEN ELIMINAR · ' + free.length + '</span>' +
                '<ul class="sap-del__pick">' + free.map(function (p) {
                    var w = p.warnings;
                    var note = w.length
                        ? w.map(function (x) { return depTitle(x) + (x.detail ? ' (' + x.detail + ')' : ''); }).join(' · ') + (w[0].effect ? ' — ' + w[0].effect : '')
                        : 'Sin dependencias' + (filesTxt(p) ? ' · ' + filesTxt(p) + ' van a la papelera con él.' : '.');
                    return '<li><label><input class="sap-del__chk" type="checkbox" data-del="' + p.id + '"' + (cfg.canDelete ? ' checked' : ' disabled') +
                        ' aria-label="Incluir ' + esc(p.name) + '">' +
                        '<span class="sap-del__pbody"><span class="sap-del__ptop"><b>' + esc(p.name) + '</b><span class="sap-del__psku">' + esc(p.sku) + '</span></span>' +
                        '<span class="sap-del__note' + (w.length ? ' is-warn' : '') + '">' + esc(cfg.canDelete ? note : 'Tu rol no puede eliminar productos.') + '</span></span></label></li>';
                }).join('') + '</ul></div>';
        }
        if (blocked.length) {
            html += '<div class="sap-del__grp"><span class="sap-del__grph sap-del__grph--bad">' + svg(I.bad, 14, 2.4) + 'NO SE PUEDEN ELIMINAR · ' + blocked.length + '</span>' +
                '<ul class="sap-del__blocked">' + blocked.map(function (p) {
                    var canDeact = cfg.canEdit && p.is_active;
                    var links = [];
                    p.blockers.forEach(function (b) { links = links.concat(b.links || []); });
                    return '<li><span class="sap-del__pbody"><span class="sap-del__ptop"><b>' + esc(p.name) + '</b><span class="sap-del__psku">' + esc(p.sku) + '</span></span>' +
                        '<span class="sap-del__pwhy">Tiene ' + esc(p.blockers.map(function (b) { return b.label.toLowerCase(); }).join(' y ')) + '.</span>' +
                        (links.length ? '<span class="sap-del__deplinks">' + linksHtml(links) + '</span>' : '') + '</span>' +
                        '<button type="button" class="sap-del__dbtn" data-deact="' + p.id + '"' + (canDeact ? '' : ' disabled') + '></button></li>';
                }).join('') + '</ul></div>';
        }
        body.innerHTML = html;
        handle.body.innerHTML = '';
        handle.body.appendChild(body);

        var okBtn = handle.buttons.ok;
        function picked() {
            return {
                del: Array.prototype.map.call(body.querySelectorAll('input[data-del]:checked'), function (i) { return +i.getAttribute('data-del'); }),
                deact: Object.keys(deact).filter(function (k) { return deact[k]; }).map(Number)
            };
        }
        function sync() {
            body.querySelectorAll('.sap-del__dbtn').forEach(function (b) {
                var id = b.getAttribute('data-deact');
                var p = blocked.filter(function (x) { return String(x.id) === id; })[0];
                var on = !!deact[id];
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
                b.classList.toggle('is-on', on);
                b.textContent = !p.is_active ? 'Ya está inactivo' : (on ? 'Se desactivará ✓' : 'Desactivar en su lugar');
            });
            var s = picked();
            if (s.del.length) setOk(okBtn, 'Eliminar ' + s.del.length + ' de ' + list.length + (s.deact.length ? ' y desactivar ' + s.deact.length : ''), 'del');
            else if (s.deact.length) setOk(okBtn, 'Desactivar ' + s.deact.length, 'del');
            else setOk(okBtn, 'Eliminar 0 de ' + list.length, 'off');
        }
        body.addEventListener('change', sync);
        body.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('.sap-del__dbtn');
            if (!b || b.disabled) return;
            var id = b.getAttribute('data-deact');
            deact[id] = !deact[id];
            sync();
        });
        sync();

        handle.run = function () {
            var s = picked();
            var step = Promise.resolve(true);
            return step.then(function (yes) {
                if (!yes) return false;
                var chain = s.del.length ? doDestroy(s.del, handle, true) : Promise.resolve({ deleted: [], skipped: [] });
                return chain.then(function (res) {
                    if (res === false) return false;
                    var deletedIds = (res.deleted || []).map(function (d) { return d.id; });
                    var after = function () {
                        // Los que no se borraron siguen seleccionados.
                        if (!cfg.productId && SAP.selection) {
                            SAP.selection.set(list.map(function (p) { return p.id; }).filter(function (id) { return deletedIds.indexOf(id) === -1; }));
                        }
                    };
                    if (!s.deact.length) {
                        after();
                        reportDestroy(res);
                        notifyChanged('deleted', deletedIds);
                        return true;
                    }
                    return doDeactivate(s.deact, handle, res).then(function (r) { after(); return r; });
                });
            });
        };
    }

    // ── Llamadas ──────────────────────────────────────────────────────────

    function doDeactivate(ids, handle, destroyRes) {
        return SAP.fetchJson(cfg.deactivate, { method: 'POST', body: { ids: ids } }).then(function (r) {
            if (!r.ok) {
                SAP.status((r.data && r.data.message) || 'No se pudo desactivar.', 'bad');
                return false;
            }
            var msg = r.data.message;
            if (destroyRes && destroyRes.deleted && destroyRes.deleted.length) {
                msg = plural(destroyRes.deleted.length, 'producto eliminado', 'productos eliminados') + ' y ' +
                    plural(r.data.count, 'desactivado', 'desactivados') + '.';
                notifyChanged('deleted', destroyRes.deleted.map(function (d) { return d.id; }));
            }
            var undo = function () { undoDeactivate(r.data.token); };
            SAP.toast(msg, { title: destroyRes && destroyRes.deleted && destroyRes.deleted.length ? 'Eliminado' : 'Desactivado', tone: 'ok', timeout: 8000, action: { label: 'Deshacer', onClick: undo } });
            SAP.status(msg, 'ok', { actions: [{ label: 'Deshacer', onClick: undo }] });
            notifyChanged('deactivated', r.data.ids || ids);
            return true;
        });
    }

    function undoDeactivate(token) {
        SAP.fetchJson(cfg.reactivate, { method: 'POST', body: { token: token } }).then(function (r) {
            var msg = (r.data && r.data.message) || (r.ok ? 'Se deshizo.' : 'No se pudo deshacer.');
            SAP.status(msg, r.ok ? 'ok' : 'warn');
            if (r.ok) notifyChanged('reactivated', []);
        });
    }

    function doDestroy(ids, handle, quiet) {
        return SAP.fetchJson(cfg.destroy, { method: 'POST', body: { ids: ids } }).then(function (r) {
            if (!r.data || (!r.ok && r.status !== 422)) {
                SAP.status((r.data && r.data.message) || 'No se pudo eliminar.', 'bad');
                return false;
            }
            if (quiet) return r.data;
            reportDestroy(r.data);
            var deletedIds = (r.data.deleted || []).map(function (d) { return d.id; });
            if (cfg.productId && deletedIds.indexOf(cfg.productId) !== -1) {
                try { sessionStorage.setItem('sap:flash', JSON.stringify({ message: r.data.message, tone: 'ok', trashed: deletedIds })); } catch (e) {}
                SAP.dirty && SAP.dirty.set(false);
                window.location.href = cfg.index;
                return true;
            }
            notifyChanged('deleted', deletedIds);
            return true;
        });
    }

    function reportDestroy(data) {
        var tone = data.skipped && data.skipped.length ? (data.deleted && data.deleted.length ? 'warn' : 'bad') : 'ok';
        var ids = (data.deleted || []).map(function (d) { return d.id; });
        var actions = [];
        if (ids.length && cfg.canEdit && cfg.trashRestore) {
            actions.push({ label: 'Deshacer', onClick: function () { undoTrash(ids); } });
        }
        if (ids.length && cfg.trashUrl) {
            actions.push({ label: 'Ver papelera', onClick: function () { window.location.href = cfg.trashUrl; } });
        }
        SAP.status(data.message, tone, actions.length ? { actions: actions } : {});
        // Aviso del diseño (ProductoEliminado): título «Eliminado», texto y «Deshacer».
        SAP.toast(data.message, { title: ids.length ? 'Eliminado' : 'No se eliminó', tone: tone, timeout: 8000, action: actions[0] });
    }

    function undoTrash(ids) {
        SAP.fetchJson(cfg.trashRestore, { method: 'POST', body: { ids: ids } }).then(function (r) {
            var msg = (r.data && r.data.message) || (r.ok ? 'Se deshizo.' : 'No se pudo deshacer.');
            SAP.status(r.ok ? 'Se deshizo: ' + msg.charAt(0).toLowerCase() + msg.slice(1) : msg, r.ok ? 'ok' : 'warn');
            if (r.ok) notifyChanged('restored', ids);
        });
    }

    // ── Entrada ───────────────────────────────────────────────────────────

    function open() {
        if (busy) return;
        var ids = currentIds();
        if (!ids.length) {
            SAP.status('Elige al menos un producto para eliminar.', 'warn');
            return;
        }
        busy = true;
        var single = ids.length === 1;
        var handle = SAP.dialog.open({
            title: single ? 'Eliminar producto' : 'Eliminar ' + ids.length + ' productos',
            content: '<div class="sap-del__loading">Revisando dónde se usa…</div>',
            width: single ? 660 : 700,
            className: 'sap-dialog--del' + (single ? '' : ' sap-dialog--del-lote'),
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                {
                    id: 'ok', label: 'Continuar', primary: true, disabled: true,
                    onClick: function (h) { return h.run ? h.run() : false; }
                }
            ],
            onClose: function () { busy = false; }
        });
        dress(handle, { foot: single ? 'Esc cancela · Enter confirma la opción elegida' : 'Van a la papelera ' + cfg.days + ' días; puedes restaurarlos.' });
        setOk(handle.buttons.ok, 'Continuar', 'off');
        // Enter confirma la opción elegida (salvo sobre Cancelar, ✕ o un enlace).
        handle.el.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.defaultPrevented) return;
            var t = e.target;
            if (t === handle.buttons.cancel || t === handle.buttons.ok || (t.closest && t.closest('a, .sap-dialog__x, .sap-del__dbtn'))) return;
            e.preventDefault();
            if (!handle.buttons.ok.disabled) handle.buttons.ok.click();
        });

        SAP.fetchJson(depsUrl(ids)).then(function (r) {
            if (!r.ok || !r.data) {
                handle.body.innerHTML = '<div class="sap-del__loading">' + esc((r.data && r.data.message) || 'No se pudo revisar dónde se usa.') + '</div>';
                return;
            }
            var list = r.data.products || [];
            if (!list.length) {
                handle.body.innerHTML = '<div class="sap-del__loading">Los productos elegidos ya no existen.</div>';
                return;
            }
            if (list.length === 1) openSingle(list[0], handle);
            else openBatch(list, handle);
        }).catch(function () {
            handle.body.innerHTML = '<div class="sap-del__loading">No se pudo revisar dónde se usa. Intenta de nuevo.</div>';
        });
    }

    document.addEventListener('sap:action', function (e) {
        if (e.detail && e.detail.id === 'delete') open();
    });

    // Aviso que dejó un borrado desde la Ficha al volver al listado.
    try {
        var flash = sessionStorage.getItem('sap:flash');
        if (flash && !cfg.productId) {
            sessionStorage.removeItem('sap:flash');
            var f = JSON.parse(flash);
            setTimeout(function () {
                if (f.trashed && f.trashed.length) reportDestroy({ message: f.message, deleted: f.trashed.map(function (id) { return { id: id }; }), skipped: [] });
                else SAP.status(f.message, f.tone || 'ok');
            }, 0);
        }
    } catch (e) {}

    window.SAP_DELETE = { open: open };
})();
