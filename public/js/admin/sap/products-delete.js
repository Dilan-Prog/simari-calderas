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

    // ── Render de dependencias ────────────────────────────────────────────

    function linksHtml(links) {
        if (!links || !links.length) return '';
        return '<span class="sap-del__links">' + links.map(function (l) {
            return l.url ? '<a href="' + esc(l.url) + '" target="_blank" rel="noopener">' + esc(l.text) + '</a>' : esc(l.text);
        }).join(' ') + '</span>';
    }
    function depItem(kind, d) {
        return '<li>' +
            '<span class="sap-del__kind sap-del__kind--' + kind + '">' + (kind === 'block' ? 'Bloquea' : 'Aviso') + '</span>' +
            '<span><span class="sap-del__label">' + esc(d.label) + '</span>' + (d.count > 1 ? ' (' + d.count + ')' : '') + ' ' + linksHtml(d.links) + '</span>' +
            (d.detail ? '<span class="sap-del__detail">' + esc(d.detail) + '</span>' : '') +
            (d.effect ? '<span class="sap-del__effect">' + esc(d.effect) + '</span>' : '') +
            '</li>';
    }
    function depsSection(p) {
        var nb = p.blockers.length, nw = p.warnings.length;
        var head = '<div class="sap-del__h">Dónde se usa <small>' +
            (nb || nw ? [nb ? plural(nb, 'bloquea', 'bloquean') : '', nw ? plural(nw, 'aviso', 'avisos') : ''].filter(Boolean).join(' · ') : '') +
            '</small></div>';
        if (!nb && !nw) return head + '<div class="sap-del__none">No se usa en pedidos, compras, inventario ni otros documentos.</div>';
        return head + '<ul class="sap-del__list">' +
            p.blockers.map(function (d) { return depItem('block', d); }).join('') +
            p.warnings.map(function (d) { return depItem('warn', d); }).join('') + '</ul>';
    }

    // ── Diálogo de un producto ────────────────────────────────────────────

    function openSingle(p, handle) {
        var hasDeps = p.blockers.length || p.warnings.length;
        var canDeactivate = cfg.canEdit && p.is_active;
        var canDel = cfg.canDelete && p.deletable;
        var choice = (hasDeps || !canDel) && canDeactivate ? 'deactivate' : (canDel ? 'delete' : (canDeactivate ? 'deactivate' : null));

        var files = [];
        if (p.files.images) files.push(plural(p.files.images, 'imagen', 'imágenes'));
        if (p.files.documents) files.push(plural(p.files.documents, 'documento', 'documentos'));

        var body = el('div', { class: 'sap-del' });
        body.innerHTML =
            '<dl class="sap-del__card">' +
            '<div><dt>SKU</dt><dd>' + esc(p.sku) + '</dd></div>' +
            '<div><dt>Precio</dt><dd>' + money(p.price) + '</dd></div>' +
            '<div><dt>Existencia</dt><dd>' + esc(p.stock) + '</dd></div>' +
            '<div><dt>Estatus</dt><dd>' + esc(p.status) + '</dd></div>' +
            '<div style="grid-column: span 2"><dt>Archivos</dt><dd>' + (files.length ? esc(files.join(' y ')) : 'Sin imágenes ni documentos') + '</dd></div>' +
            '</dl>' +
            depsSection(p) +
            '<div class="sap-del__opts" role="radiogroup" aria-label="Qué hacer">' +
            option('deactivate', 'Desactivar en su lugar', true,
                p.is_active ? 'Se oculta de la tienda y de las cotizaciones nuevas. Todo lo demás se conserva y se puede deshacer.' : 'El producto ya está inactivo.',
                !canDeactivate) +
            option('delete', 'Eliminar (a la papelera)', false,
                p.deletable
                    ? 'Va a la papelera ' + cfg.days + ' días' + (files.length ? ' con ' + esc(files.join(' y ')) : '') + '; se puede restaurar.'
                    : 'No disponible: ' + esc(p.blockers.map(function (b) { return b.label.toLowerCase(); }).join(', ')) + '.',
                !canDel) +
            '</div>' +
            '<div class="sap-del__irrev" data-irrev hidden>Deja de verse en la tienda y en el catálogo. Pasados ' + cfg.days + ' días se borra solo.</div>';

        handle.body.innerHTML = '';
        handle.body.appendChild(body);

        var okBtn = handle.buttons.ok;
        function sync() {
            body.querySelectorAll('.sap-del__opt').forEach(function (o) {
                var input = o.querySelector('input');
                o.classList.toggle('is-checked', input.checked);
            });
            body.querySelector('[data-irrev]').hidden = choice !== 'delete';
            if (!choice) {
                okBtn.disabled = true;
                okBtn.textContent = 'Nada que hacer';
            } else if (choice === 'delete') {
                okBtn.disabled = false;
                okBtn.textContent = 'Eliminar (a la papelera)';
                okBtn.className = 'sap-btn sap-btn--primary sap-btn--danger sap-btn--filled';
            } else {
                okBtn.disabled = false;
                okBtn.textContent = 'Desactivar producto';
                okBtn.className = 'sap-btn sap-btn--primary';
            }
        }
        body.querySelectorAll('input[name="sapDelChoice"]').forEach(function (r) {
            if (r.value === choice) r.checked = true;
            r.addEventListener('change', function () { choice = r.value; sync(); });
        });
        sync();

        handle.run = function () {
            if (choice === 'deactivate') return doDeactivate([p.id], handle);
            if (choice === 'delete') return doDestroy([p.id], handle);
            return false;
        };
    }

    function option(value, title, recommended, text, disabled) {
        return '<label class="sap-del__opt' + (disabled ? ' is-disabled' : '') + '">' +
            '<input type="radio" name="sapDelChoice" value="' + value + '"' + (disabled ? ' disabled' : '') + '>' +
            '<strong>' + esc(title) + (recommended && !disabled ? '<span class="sap-del__rec">Recomendado</span>' : '') + '</strong>' +
            '<span>' + text + '</span></label>';
    }

    // ── Diálogo en lote ───────────────────────────────────────────────────

    function openBatch(list, handle) {
        var free = list.filter(function (p) { return p.deletable; });
        var blocked = list.filter(function (p) { return !p.deletable; });
        var body = el('div', { class: 'sap-del' });

        var html = '<p style="margin:0 0 6px">' + plural(free.length, 'se puede eliminar', 'se pueden eliminar') + ' · ' +
            plural(blocked.length, 'no', 'no') + '.</p>';

        if (free.length) {
            html += '<div class="sap-del__h">Se pueden eliminar <small>' + (cfg.canDelete ? 'desmarca los que quieras conservar' : 'tu rol no puede eliminar') + '</small></div>' +
                '<ul class="sap-del__group">' + free.map(function (p) {
                    var warn = p.warnings.map(function (w) { return w.label + (w.detail ? ': ' + w.detail : ''); }).join(' · ');
                    return '<li><div class="sap-del__row"><label>' +
                        '<input type="checkbox" data-del="' + p.id + '"' + (cfg.canDelete ? ' checked' : ' disabled') + '>' +
                        '<span><span class="sap-del__sku">' + esc(p.sku) + '</span> ' + esc(p.name) + '</span></label></div>' +
                        (warn ? '<div class="sap-del__sub">Aviso: ' + esc(warn) + '</div>' : '') + '</li>';
                }).join('') + '</ul>';
        }
        if (blocked.length) {
            html += '<div class="sap-del__h">No se pueden eliminar <small>se usan en otros documentos</small></div>' +
                '<ul class="sap-del__group">' + blocked.map(function (p) {
                    var canDeact = cfg.canEdit && p.is_active;
                    return '<li><div class="sap-del__row"><span style="flex:1"><span class="sap-del__sku">' + esc(p.sku) + '</span> ' + esc(p.name) + '</span>' +
                        '<label class="sap-del__toggle"><input type="checkbox" data-deact="' + p.id + '"' + (canDeact ? ' checked' : ' disabled') + '> ' +
                        (p.is_active ? 'Desactivar en su lugar' : 'Ya está inactivo') + '</label></div>' +
                        '<div class="sap-del__sub">' + p.blockers.map(function (b) {
                            return esc(b.label) + (b.detail ? ': ' + esc(b.detail) : '') + ' ' + linksHtml(b.links);
                        }).join('<br>') + '</div></li>';
                }).join('') + '</ul>';
        }
        html += '<div class="sap-del__irrev" data-irrev hidden>Van a la papelera ' + cfg.days + ' días; puedes restaurarlos.</div>';
        body.innerHTML = html;
        handle.body.innerHTML = '';
        handle.body.appendChild(body);

        var okBtn = handle.buttons.ok;
        function picked() {
            return {
                del: Array.prototype.map.call(body.querySelectorAll('input[data-del]:checked'), function (i) { return +i.getAttribute('data-del'); }),
                deact: Array.prototype.map.call(body.querySelectorAll('input[data-deact]:checked'), function (i) { return +i.getAttribute('data-deact'); })
            };
        }
        function sync() {
            var s = picked();
            var parts = [];
            if (s.del.length) parts.push('Eliminar ' + s.del.length + ' de ' + list.length);
            if (s.deact.length) parts.push((parts.length ? 'desactivar ' : 'Desactivar ') + s.deact.length);
            okBtn.textContent = parts.length ? parts.join(' y ') : 'Nada que hacer';
            okBtn.disabled = !parts.length;
            okBtn.className = 'sap-btn sap-btn--primary' + (s.del.length ? ' sap-btn--danger sap-btn--filled' : '');
            body.querySelector('[data-irrev]').hidden = !s.del.length;
        }
        body.addEventListener('change', sync);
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
            SAP.toast(msg, { tone: 'ok', timeout: 8000, action: { label: 'Deshacer', onClick: undo } });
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
        SAP.toast(data.message, { tone: tone, timeout: 8000, action: actions[0] });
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
            width: single ? 620 : 680,
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                {
                    id: 'ok', label: 'Continuar', primary: true, disabled: true,
                    onClick: function (h) { return h.run ? h.run() : false; }
                }
            ],
            onClose: function () { busy = false; }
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
            if (list.length === 1) {
                var titleEl = handle.el.querySelector('.sap-dialog__title');
                if (titleEl) titleEl.textContent = '¿Eliminar «' + list[0].name + '»?';
                openSingle(list[0], handle);
            } else {
                var t = handle.el.querySelector('.sap-dialog__title');
                if (t) t.textContent = 'Eliminar ' + list.length + ' productos';
                openBatch(list, handle);
            }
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
