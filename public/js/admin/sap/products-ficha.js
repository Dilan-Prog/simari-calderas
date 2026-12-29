/*
 * Ficha de producto estilo SAP (Productos v2): Ver / Editar / Crear.
 *
 * Depende de la capa compartida window.SAP (sap-shell.js, sap-f4.js, sap-tabs.js) cuando existe, pero
 * no se rompe si falta algo: cada uso pasa por un envoltorio con plan B.
 *
 * Guardar manda el formulario con los MISMOS nombres de campo que la vista clásica a
 * admin.products.store / admin.products.update con Accept: application/json.
 */
(function () {
    'use strict';

    var C = window.SAP_FICHA_CONFIG;
    var form = document.getElementById('sapFichaForm');
    if (!C || !form) return;

    var MODE = C.mode;
    var IS_VIEW = MODE === 'ver';
    var IS_CREATE = MODE === 'crear';
    var IN_POPUP = window.parent !== window && /[?&]popup=1\b/.test(window.location.search);
    var MAX_HISTORY = 80;

    /* ───────────── utilidades ───────────── */
    function qs(sel, root) { return (root || document).querySelector(sel); }
    function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
    function sap() { return window.SAP || {}; }
    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined && text !== null) n.textContent = text;
        return n;
    }
    function status(msg, tone, opts) {
        var S = sap();
        if (S.status) { S.status(msg, tone || 'info', opts || {}); return; }
        if (window.console) console.log('[ficha]', tone || 'info', msg);
    }
    function toast(msg, opts) {
        var S = sap();
        if (S.toast) { S.toast(msg, opts || {}); return; }
        status(msg, (opts && opts.tone) || 'info');
    }
    function confirmBox(opts) {
        var S = sap();
        if (S.confirm) return S.confirm(opts);
        return Promise.resolve(window.confirm((opts.title ? opts.title + '\n\n' : '') + (opts.message || '')));
    }
    function setAction(id, enabled) { var S = sap(); if (S.actions && S.actions.setEnabled) S.actions.setEnabled(id, !!enabled); }
    function tabBadge(key, badge) { var S = sap(); if (S.tabs && S.tabs.setBadge) S.tabs.setBadge(key, badge); }
    function tabCount(key, n) { var S = sap(); if (S.tabs && S.tabs.setCount) S.tabs.setCount(key, n); }
    function showTab(key) {
        var S = sap();
        if (S.tabs && S.tabs.show) { S.tabs.show(key); return; }
        qsa('[data-sap-tab-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-sap-tab-panel') !== key; });
    }
    function currentTabKey() {
        var S = sap();
        if (S.tabs && S.tabs.current) { try { return S.tabs.current(); } catch (x) { /* nada */ } }
        var on = qs('[data-sap-tab][aria-selected="true"]');
        return on ? on.getAttribute('data-sap-tab') : null;
    }
    function hhmm() { var d = new Date(); return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }
    function slugify(text) {
        return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
            .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80).replace(/-+$/, '');
    }
    function parseMoney(v) {
        if (v === null || v === undefined) return NaN;
        v = String(v).replace(/[$,\s]/g, '');
        if (v === '') return NaN;
        return /^\d+(\.\d{0,2})?$/.test(v) ? parseFloat(v) : NaN;
    }
    function fmt(n) { return (Math.round(n * 100) / 100).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function tabLabel(key) { return (C.tabs && C.tabs[key]) || key; }
    function joinEs(list) {
        if (list.length <= 1) return list.join('');
        return list.slice(0, -1).join(', ') + ' y ' + list[list.length - 1];
    }

    /* ───────────── F4 (envoltorio sobre SAP.f4) ───────────── */
    /* El componente <x-sap.f4-field> guarda sus filas en data-sap-f4-rows y los hidden en [data-f4-hidden]. */
    function f4Host(name) { return qs('[data-sap-f4][data-name="' + name + '"]', form); }
    function f4Wrap(name) { var h = f4Host(name); return qs('#fld-' + name) || (h && h.closest('[data-field]')) || h; }
    function f4Rows(name) {
        var h = f4Host(name);
        if (!h) return [];
        try {
            return (JSON.parse(h.getAttribute('data-sap-f4-rows') || '[]') || []).map(function (r) {
                return { id: String(r.id), label: String(r.label || r.id) };
            });
        } catch (x) { return []; }
    }
    function f4Values(name) { return f4Rows(name).map(function (r) { return r.id; }).filter(function (v) { return v !== ''; }); }
    function f4Value(name) { var v = f4Values(name); return v.length ? v[0] : ''; }
    function f4Display(name) { return f4Rows(name).map(function (r) { return r.label; }).join(', '); }
    /** Pone el valor de un campo F4 sin abrir la ayuda (rows = [{id,label}]). */
    function f4Set(name, rows) {
        var h = f4Host(name);
        if (!h) return;
        var S = sap();
        if (S.f4 && S.f4.field && S.f4.field.set) {
            S.f4.field.set(h, rows || [], true);
        } else {
            h.setAttribute('data-sap-f4-rows', JSON.stringify(rows || []));
            var hid = qs('[data-f4-hidden] input', h); if (hid) hid.value = rows && rows[0] ? rows[0].id : '';
            var disp = qs('[data-f4-display]', h); if (disp) disp.value = rows && rows[0] ? rows[0].label : '';
        }
        h.dispatchEvent(new CustomEvent('sap:f4-change', { bubbles: true, detail: { rows: rows || [], programmatic: true } }));
    }
    function f4Open(opts) {
        var S = sap();
        if (S.f4 && S.f4.open) { S.f4.open(opts); return; }
        status('La ayuda de búsqueda (F4) aún no está disponible en esta página.', 'warn');
    }

    /* ───────────── modo Ver: todo de solo lectura ───────────── */
    var viewHintShown = false;
    if (IS_VIEW) {
        qsa('[data-track], input, textarea, select', form).forEach(function (i) {
            if (i.type === 'hidden') return;
            if (i.closest('.sapf-blocks-host')) return;
            if (i.tagName === 'SELECT' || i.type === 'checkbox' || i.type === 'radio' || i.type === 'file') i.disabled = true;
            else i.readOnly = true;
        });
        form.addEventListener('click', function (e) {
            var t = e.target;
            if (t.closest('.sapf-blocks-host') || t.closest('.sapf-tile') || t.closest('a')) return;
            if (t.closest('.sapf-field, .sapf-switch, .sapf-f4wrap, button')) {
                if (!viewHintShown) {
                    viewHintShown = true;
                    status(C.canEdit ? 'Estás en modo Ver: toca «Editar» para cambiar los datos.' : 'Solo lectura: no tienes permiso para editar productos.', 'info');
                }
            }
        }, true);
    }

    /* ───────────── lectura/escritura de campos y estado inicial ───────────── */
    var tracked = qsa('[data-track]', form);
    function readEl(i) { return (i.type === 'checkbox' || i.type === 'radio') ? !!i.checked : i.value; }
    function writeEl(i, v) {
        if (i.type === 'checkbox' || i.type === 'radio') i.checked = !!v; else i.value = v;
    }
    var initial = new Map();
    tracked.forEach(function (i) { initial.set(i, readEl(i)); });

    var F4_FIELDS = ['material_type_id', 'brand_id', 'category_id', 'primary_supplier_id', 'primary_supplier_sku', 'additional_category_ids', 'tags_list', 'canonical_product_id', 'availability', 'currency', 'stock_unit'];
    var F4_MULTI = { additional_category_ids: true, tags_list: true };
    var f4Initial = {};
    function f4State(name) { return { values: f4Values(name).join('|'), display: f4Display(name) }; }
    F4_FIELDS.forEach(function (n) { if (f4Wrap(n)) f4Initial[n] = f4State(n); });

    var extraDirty = { images: false, docs: false };

    function fieldLabel(wrapper) {
        if (!wrapper) return '';
        var l = qs('label', wrapper) || qs('strong', wrapper);
        return l ? l.textContent.replace(/\*/g, '').replace(/\s+/g, ' ').trim().split('  ')[0] : (wrapper.getAttribute('data-field') || '');
    }

    function changedFields() {
        var out = [];
        tracked.forEach(function (i) {
            if (!i.isConnected) return;
            var a = initial.has(i) ? initial.get(i) : (i.type === 'checkbox' ? false : '');
            var b = readEl(i);
            if (String(a) !== String(b)) {
                var w = i.closest('[data-field]');
                out.push({ el: i, wrapper: w, before: a, after: b });
            }
        });
        Object.keys(f4Initial).forEach(function (n) {
            var now = f4State(n);
            if (now.values !== f4Initial[n].values) {
                out.push({ wrapper: f4Wrap(n), before: f4Initial[n].display, after: now.display });
            }
        });
        return out;
    }

    function isDirty() {
        if (IS_VIEW) return false;
        return changedFields().length > 0 || extraDirty.images || extraDirty.docs || specsDirty || faqsDirty;
    }

    var lastDirty = null;
    function refreshDirty() {
        var d = isDirty();
        if (d !== lastDirty) {
            lastDirty = d;
            var S = sap();
            if (S.dirty && S.dirty.set) S.dirty.set(d);
            var pill = qs('#sapfDirtyPill');
            if (pill) pill.hidden = !d;
            if (!IS_CREATE) { setAction('save', d && !lockLost); setAction('discard', d); setAction('save-version', d); }
            else { setAction('discard', d); }
        }
        renderDiff();
    }

    /* ───────────── deshacer / rehacer de campo ───────────── */
    var undoStack = [];
    var redoStack = [];
    var lastValue = new Map();
    var sealed = true;
    tracked.forEach(function (i) { lastValue.set(i, readEl(i)); });
    var f4Last = {};
    Object.keys(f4Initial).forEach(function (n) { f4Last[n] = f4Rows(n); });
    var applyingHistory = false;

    function pushHistory(entry) {
        if (applyingHistory) return;
        var top = undoStack[undoStack.length - 1];
        if (!sealed && top && top.el && entry.el && top.el === entry.el) {
            top.next = entry.next;
        } else {
            undoStack.push(entry);
            if (undoStack.length > MAX_HISTORY) undoStack.shift();
        }
        redoStack = [];
        sealed = !entry.el; // los F4 nunca se fusionan
        syncUndoButtons();
    }
    function syncUndoButtons() {
        setAction('undo', undoStack.length > 0);
        setAction('redo', redoStack.length > 0);
    }
    function applyEntry(entry, useNext) {
        applyingHistory = true;
        var value = useNext ? entry.next : entry.prev;
        if (entry.el) {
            writeEl(entry.el, value);
            lastValue.set(entry.el, value);
            entry.el.dispatchEvent(new Event('input', { bubbles: true }));
            entry.el.dispatchEvent(new Event('change', { bubbles: true }));
            focusField(entry.el.closest('[data-field]'), entry.el);
        } else if (entry.f4) {
            f4Set(entry.f4, value, !!F4_MULTI[entry.f4]);
            f4Last[entry.f4] = value;
            focusField(f4Wrap(entry.f4));
        } else if (entry.custom) {
            (useNext ? entry.redo : entry.undo)();
        }
        applyingHistory = false;
        sealed = true;
        refreshAll();
    }
    function undo() {
        var e = undoStack.pop();
        if (!e) return;
        applyEntry(e, false);
        redoStack.push(e);
        syncUndoButtons();
        status('Deshecho: ' + (e.label || 'último cambio'), 'info');
    }
    function redo() {
        var e = redoStack.pop();
        if (!e) return;
        applyEntry(e, true);
        undoStack.push(e);
        syncUndoButtons();
    }

    form.addEventListener('input', function (e) {
        var i = e.target;
        if (!i.hasAttribute || !i.hasAttribute('data-track')) return;
        if (!lastValue.has(i)) lastValue.set(i, initial.has(i) ? initial.get(i) : '');
        var prev = lastValue.get(i);
        var next = readEl(i);
        if (String(prev) === String(next)) return;
        pushHistory({ el: i, prev: prev, next: next, label: fieldLabel(i.closest('[data-field]')) });
        lastValue.set(i, next);
        clearFieldError(i.closest('[data-field]'));
        refreshAll();
    });
    form.addEventListener('change', function (e) {
        var i = e.target;
        if (i.type === 'checkbox' || i.type === 'radio' || i.tagName === 'SELECT') {
            if (!i.hasAttribute('data-track')) return;
            var prev = lastValue.has(i) ? lastValue.get(i) : initial.get(i);
            var next = readEl(i);
            if (String(prev) !== String(next)) {
                pushHistory({ el: i, prev: prev, next: next, label: fieldLabel(i.closest('[data-field]')) });
                lastValue.set(i, next);
                sealed = true;
            }
            clearFieldError(i.closest('[data-field]'));
            refreshAll();
        }
    });
    form.addEventListener('focusout', function () { sealed = true; });

    form.addEventListener('sap:f4-change', function (e) {
        var host = e.target.closest('[data-sap-f4]');
        if (!host) return;
        var name = host.getAttribute('data-name');
        var w = f4Wrap(name) || host;
        if (!(name in f4Initial)) return;
        var rows = (e.detail && e.detail.rows) ? e.detail.rows.map(function (r) { return { id: String(r.id), label: r.label || r.name || String(r.id) }; }) : f4Rows(name);
        if (!e.detail || !e.detail.programmatic) {
            pushHistory({ f4: name, prev: f4Last[name] || [], next: rows, label: fieldLabel(w) });
        }
        f4Last[name] = rows;
        clearFieldError(w);
        onF4Changed(name, rows, !!(e.detail && e.detail.programmatic));
        refreshAll();
    });

    /* ───────────── reglas de campos ───────────── */
    var nameInput = qs('#sapfName');
    var slugInput = qs('#sapfSlug');
    var seoTitle = qs('#sapfSeoTitle');
    var seoDesc = qs('#sapfSeoDesc');
    var slugState = { checked: slugInput ? slugInput.value : '', available: true, usedBy: null };
    var slugTimer = null;

    function seoSuggestion() {
        var n = (nameInput && nameInput.value || '').trim();
        if (!n) return '';
        var s = n + ' | Equiterm';
        return s.length <= 60 ? s : n.slice(0, 60);
    }

    if (nameInput && !IS_VIEW) {
        nameInput.addEventListener('input', function () {
            if (slugInput && slugInput.getAttribute('data-manual') !== '1') {
                slugInput.value = slugify(nameInput.value);
                lastValue.set(slugInput, slugInput.value);
                scheduleSlugCheck();
            }
            if (seoTitle && seoTitle.getAttribute('data-manual') !== '1') {
                seoTitle.value = seoSuggestion();
                lastValue.set(seoTitle, seoTitle.value);
            }
        });
    }
    if (slugInput && !IS_VIEW) {
        slugInput.addEventListener('input', function () {
            slugInput.setAttribute('data-manual', '1');
            var b = qs('#sapfSlugBadge'); if (b) b.textContent = 'Personalizado';
            var s = qs('#sapfSlugSuggest'); if (s) s.hidden = false;
            scheduleSlugCheck();
        });
        var sugBtn = qs('#sapfSlugSuggest');
        if (sugBtn) sugBtn.addEventListener('click', function () {
            var prev = slugInput.value;
            slugInput.value = slugify(nameInput ? nameInput.value : '');
            slugInput.setAttribute('data-manual', '0');
            pushHistory({ el: slugInput, prev: prev, next: slugInput.value, label: 'Slug' });
            lastValue.set(slugInput, slugInput.value);
            sugBtn.hidden = true;
            var b = qs('#sapfSlugBadge'); if (b) b.textContent = 'Sugerido del nombre';
            scheduleSlugCheck();
            refreshAll();
        });
    }
    function scheduleSlugCheck() {
        clearTimeout(slugTimer);
        slugTimer = setTimeout(checkSlug, 350);
    }
    function checkSlug() {
        if (!slugInput || !C.slugCheckUrl) return Promise.resolve();
        var v = slugInput.value.trim();
        if (!v) { slugState = { checked: '', available: true, usedBy: null }; return Promise.resolve(); }
        var url = C.slugCheckUrl + '?slug=' + encodeURIComponent(v) + (C.productId ? '&ignore=' + C.productId : '');
        return fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) return;
                slugState = { checked: v, available: !!d.available, usedBy: d.used_by };
                var w = qs('#fld-slug');
                if (!d.available && d.used_by) setFieldError(w, 'Este slug ya lo usa «' + d.used_by.name + '»; usa uno distinto.');
                else clearFieldError(w);
                refreshAll();
            }).catch(function () {});
    }

    if (seoTitle && !IS_VIEW) {
        seoTitle.addEventListener('input', function () {
            seoTitle.setAttribute('data-manual', '1');
            var b = qs('#sapfSeoBadge'); if (b) b.textContent = 'Personalizado';
            var s = qs('#sapfSeoSuggest'); if (s) s.hidden = false;
        });
        var seoBtn = qs('#sapfSeoSuggest');
        if (seoBtn) seoBtn.addEventListener('click', function () {
            var prev = seoTitle.value;
            seoTitle.value = seoSuggestion();
            seoTitle.setAttribute('data-manual', '0');
            pushHistory({ el: seoTitle, prev: prev, next: seoTitle.value, label: 'Título SEO' });
            lastValue.set(seoTitle, seoTitle.value);
            seoBtn.hidden = true;
            refreshAll();
        });
        if (IS_CREATE && !seoTitle.value && nameInput && nameInput.value) seoTitle.value = seoSuggestion();
    }

    /* Tipo de material: sugerido por la categoría. */
    var typesByCode = {};
    (C.materialTypes || []).forEach(function (t) { typesByCode[t.code] = t; });
    function suggestTypeCode(path) {
        var p = String(path || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        if (/refacci/.test(p)) return 'ERSA';
        if (/quimic/.test(p)) return 'QUIM';
        return 'FERT';
    }
    function currentTypeCode() {
        var id = f4Value('material_type_id');
        var t = (C.materialTypes || []).filter(function (x) { return String(x.id) === String(id); })[0];
        return t ? t.code : '';
    }
    var typeSuggestBtn = qs('#sapfTipoSuggest');
    var typeIsSuggested = IS_CREATE && !f4Value('material_type_id');
    function applySuggestedType(force) {
        if (!C.hasMaterialTypes) return;
        var code = suggestTypeCode(f4Display('category_id'));
        var t = typesByCode[code];
        if (!t || !t.is_active) return;
        if (force || typeIsSuggested || !f4Value('material_type_id')) {
            var prev = f4Rows('material_type_id');
            var rows = [{ id: String(t.id), label: t.code + ' · ' + t.name }];
            f4Set('material_type_id', rows, false);
            if (force) pushHistory({ f4: 'material_type_id', prev: prev, next: rows, label: 'Tipo de material' });
            f4Last.material_type_id = rows;
            typeIsSuggested = true;
            var b = qs('#sapfTipoBadge'); if (b) b.textContent = 'Sugerido por la categoría';
            if (typeSuggestBtn) typeSuggestBtn.hidden = true;
        }
    }
    if (typeSuggestBtn) typeSuggestBtn.addEventListener('click', function () { applySuggestedType(true); refreshAll(); });
    /** El diálogo F4 de Tipo de material ofrece «Usar sugerido» (el tipo que corresponde a la categoría). */
    function syncTypeSuggestion() {
        var host = f4Host('material_type_id');
        if (!host || !C.hasMaterialTypes) return;
        var t = typesByCode[suggestTypeCode(f4Display('category_id'))];
        if (t && t.is_active) {
            host.setAttribute('data-suggest', String(t.id));
            host.setAttribute('data-suggest-label', t.code + ' · ' + t.name + (f4Value('category_id') ? ' (por la categoría)' : ''));
        } else {
            host.removeAttribute('data-suggest'); host.removeAttribute('data-suggest-label');
        }
    }

    /* Encabezado: valor con color «puesto» o «vacío» (gris), como en el diseño. */
    function headSet(sel, txt, empty) {
        var n = qs(sel); if (!n) return;
        n.textContent = txt || empty;
        n.classList.toggle('is-set', !!txt); n.classList.toggle('is-empty', !txt);
    }
    function onF4Changed(name, rows, programmatic) {
        if (name === 'category_id') {
            headSet('#sapfHeadCat', rows.length ? rows[0].label : '', 'Sin elegir');
            applySuggestedType(false);
            if (!typeIsSuggested && typeSuggestBtn) typeSuggestBtn.hidden = false;
        }
        if (name === 'material_type_id' && !programmatic) {
            typeIsSuggested = false;
            var b = qs('#sapfTipoBadge'); if (b) b.textContent = 'Elegido';
            if (typeSuggestBtn) typeSuggestBtn.hidden = !f4Value('category_id');
        }
        if (name === 'material_type_id') {
            headSet('#sapfHeadTipo', rows.length ? rows[0].label : '', 'Sin elegir');
        }
        if (name === 'primary_supplier_sku') updateHeadSupplier();
        if (name === 'brand_id') {
            headSet('#sapfHeadBrand', rows.length ? rows[0].label : '', 'Sin elegir');
        }
        if (name === 'primary_supplier_id') {
            // SKU del proveedor: su lupa lista el catálogo del proveedor elegido.
            var skuHost = f4Host('primary_supplier_sku');
            if (skuHost) {
                skuHost.setAttribute('data-params', JSON.stringify({ supplier_id: rows.length ? rows[0].id : null }));
                var ph = rows.length ? 'Selecciona un SKU… (F4)' : 'Elige proveedor primero';
                skuHost.setAttribute('data-placeholder', ph);
                var skuDisp = qs('[data-f4-display]', skuHost); if (skuDisp) skuDisp.placeholder = ph;
                if (!programmatic) f4Set('primary_supplier_sku', []);
                var S0 = sap(); if (S0.f4 && S0.f4.field && S0.f4.field.setDisabled) S0.f4.field.setDisabled(skuHost, !rows.length);
                var skuBtn = qs('[data-f4-open]', skuHost); if (skuBtn) skuBtn.disabled = !rows.length;
            }
            updateHeadSupplier();
        }
    }
    function updateHeadSupplier() {
        var hs = qs('#sapfHeadSupplier');
        if (!hs || !IS_CREATE) return;
        var name = f4Display('primary_supplier_id');
        var sku = f4Value('primary_supplier_sku');
        headSet('#sapfHeadSupplier', name ? name + ' · ' + (sku || 'SKU pendiente') : '', 'Sin proveedor');
    }
    var useInternal = qs('#sapfUseInternalSku');
    if (useInternal) useInternal.addEventListener('click', function () {
        if (!f4Value('primary_supplier_id')) { status('Elige primero el proveedor.', 'warn'); return; }
        var internal = (qs('#sapfSku') || {}).value || C.sku || '';
        if (!internal) return;
        f4Set('primary_supplier_sku', [{ id: internal, label: internal }]);
        refreshAll();
    });

    /* Disponibilidad: tiempo de entrega solo para «Sobre pedido». */
    var AVAIL = { draft: 'Borrador', available: 'Disponible', on_order: 'Sobre pedido', out_of_stock: 'Agotado', discontinued: 'Descontinuado' };
    function syncAvailability() {
        var a = f4Value('availability') || 'available';
        qsa('[data-show-if-avail]').forEach(function (n) { n.hidden = n.getAttribute('data-show-if-avail') !== a; });
        qsa('[data-avail-echo]').forEach(function (n) { n.textContent = AVAIL[a] || a; });
    }

    /* Activo y Disponibilidad van juntos: «Borrador» siempre se guarda inactivo (Products::booted), así que
       encender Activo saca de Borrador, y elegir Borrador lo apaga. Se avisa y se deshace en un solo paso. */
    var activeInput = qs('input[name="is_active"]', form);
    function availRawRows() {
        var h = f4Host('availability');
        try { return JSON.parse((h && h.getAttribute('data-sap-f4-rows')) || '[]') || []; } catch (x) { return []; }
    }
    var availRowsNow = availRawRows();
    function setActiveAndAvail(on, rows) {
        writeEl(activeInput, on);
        lastValue.set(activeInput, on);
        f4Set('availability', rows);
        refreshAll();
    }
    function linkActiveAndAvail(prev, next, msg) {
        setActiveAndAvail(next.on, next.rows);
        undoStack.pop(); // el cambio suelto que ya se anotó: queda uno solo con los dos campos
        pushHistory({ custom: true, label: 'Activo y disponibilidad',
            undo: function () { setActiveAndAvail(prev.on, prev.rows); }, redo: function () { setActiveAndAvail(next.on, next.rows); } });
        toast(msg, { tone: 'info' });
        status(msg, 'info');
    }
    if (activeInput && f4Host('availability') && !IS_VIEW) {
        form.addEventListener('change', function (e) {
            if (e.target !== activeInput || applyingHistory || !activeInput.checked || f4Value('availability') !== 'draft') return;
            linkActiveAndAvail({ on: false, rows: availRawRows() },
                { on: true, rows: [{ id: 'available', label: AVAIL.available, dot: '#16a34a' }] },
                'La disponibilidad pasó de «Borrador» a «Disponible». Si es sobre pedido o está agotado, cámbiala en Información básica.');
        });
        form.addEventListener('sap:f4-change', function (e) {
            var host = e.target.closest && e.target.closest('[data-sap-f4]');
            if (!host || host.getAttribute('data-name') !== 'availability') return;
            var before = availRowsNow;
            availRowsNow = availRawRows();
            if (applyingHistory || (e.detail && e.detail.programmatic)) return;
            var was = before.length ? String(before[0].id) : '';
            var now = f4Value('availability');
            if (now === 'draft' && activeInput.checked) {
                linkActiveAndAvail({ on: true, rows: before }, { on: false, rows: availRowsNow },
                    'Con disponibilidad «Borrador» el producto queda inactivo: se apagó «Activo».');
            } else if (was === 'draft' && now && now !== 'draft' && !activeInput.checked) {
                if (IS_CREATE) {
                    linkActiveAndAvail({ on: false, rows: before }, { on: true, rows: availRowsNow },
                        'El producto saldrá de «Borrador»: se encendió «Activo».');
                } else {
                    status('«Activo» sigue apagado: enciéndelo en Organización para mostrar el producto.', 'info');
                }
            }
        });
    }

    /* Existencia: un Servicio (DIEN) no la pide. */
    function stockRequired() { return currentTypeCode() !== 'DIEN'; }
    function syncStockRule() {
        var req = stockRequired();
        qsa('[data-stock-req]').forEach(function (n) { n.hidden = !req; });
        qsa('[data-stock-help]').forEach(function (n) { n.textContent = req ? 'Puede ser 0 si se vende bajo pedido.' : 'Un servicio no lleva existencia.'; });
    }

    /* Estatus del encabezado según Activo. */
    function syncHeadStatus() {
        var chip = qs('#sapfHeadStatus');
        var active = qs('input[name="is_active"]');
        if (!chip || !active) return;
        if (IS_CREATE) return;
        var st = qs('[data-status-text]', chip);
        if (st) st.textContent = active.checked ? 'Activo' : 'Borrador · inactivo';
        chip.className = 'sapf-chip ' + (active.checked ? 'is-ok' : 'is-draft');
        var web = qs('input[name="publish_on_website"]');
        if (web && !IS_VIEW) {
            web.disabled = !active.checked;
            var sw = web.closest('.sapf-switch');
            if (sw) sw.classList.toggle('is-locked', !active.checked);
        }
    }

    /* Moneda: código junto a los importes. */
    function syncCurrency() {
        var cur = f4Value('currency') || 'MXN';
        qsa('[data-currency-code]').forEach(function (n) { n.textContent = cur; });
    }

    /* Contadores de caracteres. */
    function syncCounters() {
        qsa('[data-counter]').forEach(function (i) {
            var out = qs('[data-counter-for="' + i.id + '"]');
            if (!out) return;
            var max = parseInt(i.getAttribute('data-counter'), 10);
            out.textContent = i.value.length;
            out.parentNode.classList.toggle('is-warn', i.value.length > max * 0.9);
        });
    }

    /* Vista previa de Google. */
    function syncGooglePreview() {
        var t = qs('[data-gpreview-title]'); var d = qs('[data-gpreview-desc]'); var s = qs('[data-gpreview-slug]');
        var title = (seoTitle && seoTitle.value) || seoSuggestion() || 'Título del producto';
        if (t) t.textContent = title.length > 58 ? title.slice(0, 58) + '…' : title;
        if (d) d.textContent = (seoDesc && seoDesc.value) || 'Escribe la meta descripción para ver cómo se ve en Google.';
        if (s && slugInput) s.textContent = slugInput.value || 'slug';
        var p = qs('#sapfSlugPreview'); if (p && slugInput) p.textContent = slugInput.value || 'slug';
        var head = qs('#sapfHeadTitle');
        if (head && nameInput) head.textContent = nameInput.value || (IS_CREATE ? 'Nuevo producto' : C.productName);
        if (nameInput) headSet('#sapfHeadName', nameInput.value.trim(), 'Sin nombre');
    }

    /* Canónica. */
    var canonCheck = qs('#sapfIsCanonical');
    function syncCanonical() {
        var alt = qs('#sapfCanonicalAlt');
        if (alt && canonCheck) alt.hidden = canonCheck.checked;
    }

    /* ───────────── margen ───────────── */
    function computeMargin() {
        var price = parseMoney((qs('#sapfPrice') || {}).value);
        var costEl = qs('#sapfCost') || qs('input[name="cost"]');
        var cost = parseMoney(costEl ? costEl.value : '');
        var compare = parseMoney((qs('#sapfCompare') || {}).value);
        var ivaChk = qs('input[name="price_includes_tax"]');
        var withIva = ivaChk ? ivaChk.checked : true;
        var rate = (C.ivaRate || 16) / 100;
        if (isNaN(price) || isNaN(cost) || price <= 0) return null;
        var base = withIva ? price / (1 + rate) : price;
        var iva = base * rate;
        var util = base - cost;
        var r = {
            base: base, iva: iva, withIva: base + iva, cost: cost, util: util,
            margin: base > 0 ? util / base : 0, markup: cost > 0 ? util / cost : null,
        };
        if (!isNaN(compare) && compare > 0) {
            var cBase = withIva ? compare / (1 + rate) : compare;
            if (cBase > base) { r.compareBase = cBase; r.discount = cBase - base; r.compareMargin = (cBase - cost) / cBase; }
        }
        if (C.gateway) {
            r.commission = r.withIva * (C.gateway.percent / 100) + (C.gateway.fixed || 0);
            r.net = util - r.commission;
        }
        return r;
    }
    function lightFor(m) {
        if (m < 0.15) return ['is-bad', 'Margen bajo'];
        if (m <= 0.30) return ['is-warn', 'Margen medio'];
        return ['is-ok', 'Margen sano'];
    }
    function renderMargin() {
        var r = computeMargin();
        var kpi = qs('#sapfKpiMargin [data-margin-value]');
        if (kpi) {
            kpi.textContent = r ? (r.margin * 100).toFixed(1) + ' %' : '—';
            var k = qs('#sapfKpiMargin');
            if (k && r) { k.classList.remove('is-bad', 'is-warn', 'is-ok'); k.classList.add(lightFor(r.margin)[0]); }
        }
        var box = qs('#sapfMargin');
        if (!box) return;
        var rows = qs('[data-margin-rows]', box);
        var empty = qs('[data-margin-empty]', box);
        var light = qs('[data-margin-light]', box);
        var big = qs('[data-margin-big]', box);
        var bar = qs('[data-margin-bar]', box);
        box.classList.remove('is-bad', 'is-warn', 'is-ok');
        if (!r) {
            rows.hidden = true; empty.hidden = false;
            if (light) { light.textContent = ''; light.className = 'sapf-light'; light.hidden = true; }
            if (big) big.textContent = '—';
            if (bar) bar.style.width = '0';
            return;
        }
        rows.hidden = false; empty.hidden = true;
        box.classList.add(lightFor(r.margin)[0]);
        if (big) big.textContent = (r.margin * 100).toFixed(1) + ' %';
        if (bar) bar.style.width = Math.max(0, Math.min(100, r.margin * 100 / 0.6)) + '%';
        if (light) light.hidden = false;
        var unit = f4Value('stock_unit') || 'pieza';
        var lf = lightFor(r.margin);
        if (light) { light.textContent = lf[1]; light.className = 'sapf-light ' + lf[0]; }
        var lines = [
            ['Precio sin IVA', '$' + fmt(r.base)],
            ['IVA (+)', '$' + fmt(r.iva)],
            ['Precio con IVA', '$' + fmt(r.withIva)],
            ['Costo (−)', '$' + fmt(r.cost)],
            ['Utilidad bruta por ' + unit, '$' + fmt(r.util), r.util < 0 ? 'is-bad' : ''],
            ['Margen · Markup', (r.margin * 100).toFixed(1) + ' %' + (r.markup !== null ? ' · ' + (r.markup * 100).toFixed(1) + ' %' : ''), lf[0]],
        ];
        if (r.discount) {
            lines.push(['Descuento vs. precio de comparación', '$' + fmt(r.discount)]);
            lines.push(['Margen sin descuento', (r.compareMargin * 100).toFixed(1) + ' %']);
        }
        if (r.commission !== undefined) {
            lines.push(['Comisión de pasarela (estimado)', '−$' + fmt(r.commission)]);
            lines.push(['Utilidad neta estimada', '$' + fmt(r.net) + ' · ' + (r.base > 0 ? (r.net / r.base * 100).toFixed(1) : '0') + ' %', r.net < 0 ? 'is-bad' : '']);
        }
        var ship = parseMoney((qs('#sapfShip') || {}).value);
        if (!isNaN(ship) && ship > 0) lines.push(['Envío adicional (lo paga el cliente)', '$' + fmt(ship)]);
        rows.innerHTML = '';
        lines.forEach(function (l) {
            var d = el('div', l[2] || '');
            d.appendChild(el('dt', '', l[0]));
            d.appendChild(el('dd', '', l[1]));
            rows.appendChild(d);
        });
    }

    /* Importes: solo dígitos, un punto y 2 decimales; al salir, 2 decimales fijos. */
    qsa('[data-money]', form).forEach(function (i) {
        i.addEventListener('blur', function () {
            var v = parseMoney(i.value);
            if (!isNaN(v)) i.value = v.toFixed(2);
        });
    });

    /* ───────────── especificaciones ───────────── */
    var specsDirty = false;
    var specBody = qs('#sapfSpecs');
    function specRow(key, value, unit) {
        var tr = el('tr', 'sapf-spec');
        tr.innerHTML = '<td><input type="text" name="spec_key[]" placeholder="Ej. Potencia" data-track></td>' +
            '<td><input type="text" class="sapf-spec-value" placeholder="Ej. 20" data-track></td>' +
            '<td><input type="text" class="sapf-spec-unit" placeholder="HP" data-track></td>' +
            '<td><button type="button" class="sapf-link is-danger" data-spec-remove>Quitar</button></td>';
        var ins = qsa('input', tr);
        ins[0].value = key || ''; ins[1].value = value || ''; ins[2].value = unit || '';
        ins.forEach(function (i) { tracked.push(i); initial.set(i, i.value); lastValue.set(i, i.value); });
        return tr;
    }
    function syncSpecCount() {
        var n = qsa('.sapf-spec', specBody).length;
        var c = qs('#sapfSpecCount'); if (c) c.textContent = n;
        var e = qs('#sapfSpecEmpty'); if (e) e.hidden = n > 0;
    }
    var specAdd = qs('#sapfSpecAdd');
    if (specAdd && !IS_VIEW) specAdd.addEventListener('click', function () {
        var tr = specRow('', '', '');
        specBody.appendChild(tr);
        specsDirty = true;
        var key = qs('input', tr);
        pushHistory({ custom: true, label: 'Agregar campo', undo: function () { tr.remove(); syncSpecCount(); }, redo: function () { specBody.appendChild(tr); syncSpecCount(); } });
        syncSpecCount(); refreshAll(); key.focus();
    });
    if (specBody) specBody.addEventListener('click', function (e) {
        var b = e.target.closest('[data-spec-remove]');
        if (!b || IS_VIEW) return;
        var tr = b.closest('tr'); var next = tr.nextSibling;
        tr.remove(); specsDirty = true;
        pushHistory({ custom: true, label: 'Quitar campo', undo: function () { specBody.insertBefore(tr, next); syncSpecCount(); }, redo: function () { tr.remove(); syncSpecCount(); } });
        syncSpecCount(); refreshAll();
    });

    /* ───────────── preguntas frecuentes ───────────── */
    var faqsDirty = false;
    var faqList = qs('#sapfFaqs');
    var faqAdd = qs('#sapfFaqAdd');
    function syncFaqEmpty() { var e = qs('#sapfFaqEmpty'); if (e) e.hidden = qsa('.sapf-faq', faqList).length > 0; }
    if (faqAdd && !IS_VIEW) faqAdd.addEventListener('click', function () {
        var li = el('li', 'sapf-faq');
        li.innerHTML = '<input type="text" class="sapf-faq-q" placeholder="Pregunta" data-track>' +
            '<textarea class="sapf-faq-a" rows="2" placeholder="Respuesta" data-track></textarea>' +
            '<button type="button" class="sapf-link is-danger" data-faq-remove>Quitar</button>';
        faqList.appendChild(li);
        qsa('[data-track]', li).forEach(function (i) { tracked.push(i); initial.set(i, ''); lastValue.set(i, ''); });
        faqsDirty = true;
        pushHistory({ custom: true, label: 'Agregar pregunta', undo: function () { li.remove(); syncFaqEmpty(); }, redo: function () { faqList.appendChild(li); syncFaqEmpty(); } });
        syncFaqEmpty(); refreshAll(); qs('input', li).focus();
    });
    if (faqList) faqList.addEventListener('click', function (e) {
        var b = e.target.closest('[data-faq-remove]');
        if (!b || IS_VIEW) return;
        var li = b.closest('li'); var next = li.nextSibling;
        li.remove(); faqsDirty = true;
        pushHistory({ custom: true, label: 'Quitar pregunta', undo: function () { faqList.insertBefore(li, next); syncFaqEmpty(); }, redo: function () { li.remove(); syncFaqEmpty(); } });
        syncFaqEmpty(); refreshAll();
    });

    /* ───────────── documentos ───────────── */
    /* Documentos cargados (guardados o recién elegidos): contador de la pestaña y «x de 6». */
    function syncDocCount() {
        var n = qsa('.sapf-doc', form).filter(function (li) {
            var i = qs('[data-doc-input]', li), h = qs('[data-doc-existing-id]', li);
            return li.classList.contains('has-doc') || (i && i.files && i.files.length) || (h && h.value);
        }).length;
        var c = qs('#sapfDocCount'); if (c) c.textContent = n;
        tabCount('especificaciones', n);
    }
    /* Hay documentos por guardar: archivo nuevo o uno existente elegido de otro producto. */
    function docsDirty() {
        return qsa('[data-doc-input]', form).some(function (i) { return i.files && i.files.length; }) ||
            qsa('[data-doc-existing-id]', form).some(function (h) { return !!h.value; });
    }
    qsa('[data-doc-input]', form).forEach(function (input) {
        var li = input.closest('.sapf-doc');
        var nameBox = qs('[data-doc-name]', li);
        var original = nameBox.innerHTML;
        var clear = qs('[data-doc-clear]', li);
        var hid = qs('[data-doc-existing-id]', li);
        var reuse = qs('[data-doc-existing]', li);
        if (reuse && hid) {
            reuse.addEventListener('click', function () {
                if (IS_VIEW) { status('Toca «Editar» para cambiar los documentos.', 'info'); return; }
                if (!(window.SAP && SAP.f4 && SAP.f4.open) || !C.docLibraryUrl) return;
                var label = (qs('.sapf-doc-label', li) || {}).textContent || 'documento';
                SAP.f4.open({
                    url: C.docLibraryUrl,
                    title: 'Usar existente · ' + label.trim(),
                    selected: hid.value ? [hid.value] : [],
                    onSelect: function (rows) {
                        var r = rows && rows[0];
                        if (!r) return;
                        clearFieldError(li);
                        input.value = '';
                        hid.value = String(r.id);
                        nameBox.textContent = (r.label || r.name || 'Documento') + ' (existente' + (r.product ? ' · ' + r.product : '') + ')';
                        clear.hidden = false;
                        extraDirty.docs = docsDirty();
                        syncDocCount();
                        refreshAll();
                        status('Se ligará «' + (r.label || 'el documento') + '» al guardar · es el mismo archivo, no se duplica', 'ok');
                    }
                });
            });
        }
        input.addEventListener('change', function () {
            var f = input.files && input.files[0];
            clearFieldError(li);
            if (!f) return;
            var okType = /\.pdf$/i.test(f.name) || (input.accept.indexOf('.doc') >= 0 && /\.(docx?|pdf)$/i.test(f.name));
            if (!okType) { input.value = ''; setFieldError(li, 'Sube un PDF' + (input.accept.indexOf('.doc') >= 0 ? ' o Word' : '') + '.'); return; }
            if (f.size > C.docMaxBytes) { input.value = ''; setFieldError(li, 'El archivo pesa más de 5 MB.'); return; }
            if (hid) hid.value = '';
            nameBox.textContent = f.name + ' (nuevo)';
            clear.hidden = false;
            extraDirty.docs = docsDirty();
            syncDocCount();
            refreshAll();
        });
        clear.addEventListener('click', function () {
            input.value = ''; if (hid) hid.value = ''; nameBox.innerHTML = original; clear.hidden = true;
            extraDirty.docs = docsDirty();
            syncDocCount();
            refreshAll();
        });
        /* Con un archivo por guardar, el «Quitar» de lo guardado se oculta (ya está el «Quitar» de la selección). */
        var removeBtn = qs('[data-doc-remove]', li);
        if (removeBtn) {
            new MutationObserver(function () { removeBtn.hidden = !clear.hidden; })
                .observe(clear, { attributes: true, attributeFilter: ['hidden'] });

            /* «Quitar» del documento guardado (también el PDF roto): se borra al momento, previa confirmación. */
            removeBtn.addEventListener('click', function () {
                if (IS_VIEW || !C.canEdit) { status('Toca «Editar» para cambiar los documentos.', 'info'); return; }
                var label = removeBtn.getAttribute('data-doc-label') || 'documento';
                var file = removeBtn.getAttribute('data-doc-file') || '';
                var broken = li.classList.contains('is-broken');
                confirmBox({
                    title: '¿Quitar ' + label.toLowerCase() + '?',
                    message: (file ? '«' + file + '» ' : 'El documento ') + 'deja de estar en este producto' +
                        (broken ? ' (el archivo ya no estaba en el servidor).' : '. Si ningún otro producto lo usa, el archivo se borra del servidor.') +
                        ' Se quita al momento, sin esperar a «Guardar».',
                    confirmLabel: 'Quitar', danger: true
                }).then(function (ok) {
                    if (!ok) return;
                    removeBtn.disabled = true;
                    fetch(removeBtn.getAttribute('data-url'), {
                        method: 'DELETE', credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': C.csrf, 'X-Requested-With': 'XMLHttpRequest' }
                    }).then(function (r) {
                        return r.json().catch(function () { return {}; }).then(function (d) {
                            if (!r.ok || d.ok !== true) throw new Error(d.message || 'No se pudo quitar el documento.');
                            return d;
                        });
                    }).then(function (d) {
                        li.classList.remove('has-doc', 'is-broken');
                        original = '<span class="sapf-muted">Sin archivo</span>';
                        if (clear.hidden) nameBox.innerHTML = original;
                        var pick = qs('.sapf-doc-pick', li);
                        if (pick && pick.firstChild && pick.firstChild.nodeType === 3) pick.firstChild.nodeValue = 'Subir PDF';
                        removeBtn.remove();
                        C.brokenDocs = d.brokenDocs || [];
                        syncDocCount();
                        status(d.message || 'Documento quitado.', 'ok');
                    }).catch(function (err) {
                        removeBtn.disabled = false;
                        status(err.message, 'bad');
                    });
                });
            });
        }
    });

    /* ───────────── imágenes ───────────── */
    var gallery = qs('#sapfGallery');
    var newFiles = new Map(); // tile -> File
    var deletedIds = [];
    var initialOrder = gallery ? qsa('.sapf-tile', gallery).map(function (t) { return t.getAttribute('data-image-id'); }).join(',') : '';
    var canTouchImages = !IS_VIEW || C.canEdit;

    function tiles() { return gallery ? qsa('.sapf-tile', gallery) : []; }
    function imageCount() { return tiles().length; }
    function orderKey() { return tiles().map(function (t) { return t.getAttribute('data-image-id') || ('n' + t.getAttribute('data-new')); }).join(','); }
    function tileKey(t) { return t.getAttribute('data-image-id') || ('n' + t.getAttribute('data-new')); }
    /* Orden «natural»: las guardadas en su orden original (sin las quitadas) y luego las nuevas en el orden en que entraron.
       Si la galería difiere, el orden se modificó a mano (arrastrar, flechas, portada, mover selección). */
    function naturalOrder() {
        var keys = tiles().map(tileKey);
        var saved = initialOrder ? initialOrder.split(',').filter(function (k) { return k && keys.indexOf(k) >= 0; }) : [];
        var fresh = tiles().filter(function (t) { return t.hasAttribute('data-new'); })
            .sort(function (a, b) { return (+a.getAttribute('data-new')) - (+b.getAttribute('data-new')); }).map(tileKey);
        return saved.concat(fresh).join(',');
    }
    function syncOrderNote() {
        var note = qs('#sapfOrderNote');
        if (!note) return;
        note.hidden = IS_VIEW || orderKey() === naturalOrder();
    }

    /* Selección múltiple: clic selecciona, Ctrl/Cmd+clic agrega o quita, Shift+clic toma el rango; Esc limpia. */
    var selected = [];
    var selAnchor = null;
    function syncSelection() {
        var list = tiles();
        selected = selected.filter(function (t) { return list.indexOf(t) >= 0; });
        if (selAnchor && list.indexOf(selAnchor) < 0) selAnchor = null;
        list.forEach(function (t) {
            var on = selected.indexOf(t) >= 0;
            t.classList.toggle('is-selected', on);
            var al = (t.getAttribute('aria-label') || '').replace(/, seleccionada$/, '');
            t.setAttribute('aria-label', on ? al + ', seleccionada' : al);
        });
        var bar = qs('#sapfImgSel');
        if (!bar) return;
        bar.hidden = selected.length === 0;
        qsa('[data-imgsel-count]', bar).forEach(function (c) { c.textContent = selected.length; });
        var lbl = qs('[data-imgsel-label]', bar);
        if (lbl) lbl.textContent = selected.length === 1 ? 'imagen seleccionada' : 'imágenes seleccionadas';
    }
    function selectTile(tile, e) {
        var list = tiles();
        if (e && e.shiftKey && selAnchor && list.indexOf(selAnchor) >= 0) {
            var a = list.indexOf(selAnchor), b = list.indexOf(tile);
            var lo = Math.min(a, b), hi = Math.max(a, b);
            var range = list.slice(lo, hi + 1);
            selected = (e.ctrlKey || e.metaKey) ? selected.concat(range.filter(function (t) { return selected.indexOf(t) < 0; })) : range;
        } else if (e && (e.ctrlKey || e.metaKey)) {
            var at = selected.indexOf(tile);
            if (at >= 0) selected.splice(at, 1); else selected.push(tile);
            selAnchor = tile;
        } else {
            selected = selected.length === 1 && selected[0] === tile ? [] : [tile];
            selAnchor = tile;
        }
        syncSelection();
    }
    function clearSelection() { selected = []; selAnchor = null; syncSelection(); }
    function syncGallery() {
        var list = tiles();
        list.forEach(function (t, i) {
            t.classList.toggle('is-cover', i === 0);
            var bl = qs('[data-img="left"]', t), br = qs('[data-img="right"]', t), bc = qs('[data-img="cover"]', t);
            if (bl) bl.disabled = i === 0;
            if (br) br.disabled = i === list.length - 1;
            if (bc) bc.disabled = i === 0;
            var pos = qs('[data-img-pos]', t); if (pos) pos.textContent = i + 1;
            t.setAttribute('aria-label', (C.productName || 'Imagen') + ', posición ' + (i + 1) + ' de ' + list.length + (i === 0 ? ', portada' : ''));
        });
        var c = qs('#sapfImgCount'); if (c) c.textContent = list.length;
        tabCount('imagenes', list.length);
        extraDirty.images = !IS_VIEW && (newFiles.size > 0 || deletedIds.length > 0 || orderKey() !== initialOrder);
        syncOrderNote();
        syncSelection();
        var photo = qs('#sapfHeadPhoto');
        if (photo && list[0]) {
            var img = qs('img', list[0]);
            if (img) { photo.innerHTML = '<img src="' + img.src + '" alt="">'; photo.classList.add('has-img'); }
        }
    }

    function moveTile(tile, toIndex, opts) {
        var list = tiles();
        var from = list.indexOf(tile);
        if (from < 0 || toIndex < 0 || toIndex >= list.length || from === toIndex) return;
        var ref = toIndex > from ? list[toIndex].nextSibling : list[toIndex];
        gallery.insertBefore(tile, ref);
        if (!opts || !opts.noHistory) {
            pushHistory({ custom: true, label: 'Mover imagen', undo: function () { moveTileRaw(tile, from); }, redo: function () { moveTileRaw(tile, toIndex); } });
        }
        afterReorder();
    }
    function moveTileRaw(tile, idx) {
        var list = tiles().filter(function (t) { return t !== tile; });
        gallery.insertBefore(tile, list[idx] || null);
        afterReorder();
    }
    function afterReorder() {
        syncGallery();
        if (IS_VIEW && C.canEdit) saveOrderNow();
        refreshAll();
    }
    function saveOrderNow() {
        var ids = tiles().map(function (t) { return t.getAttribute('data-image-id'); }).filter(Boolean);
        if (!ids.length || !C.reorderUrl) return Promise.resolve(true);
        return fetch(C.reorderUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': C.csrf },
            body: JSON.stringify({ order: ids }),
        }).then(function (r) {
            if (r.ok) { if (IS_VIEW) status('Orden de imágenes guardado · ' + hhmm(), 'ok'); initialOrder = orderKey(); return true; }
            status('No se pudo guardar el orden de las imágenes.', 'bad'); return false;
        }).catch(function () { status('No se pudo guardar el orden de las imágenes.', 'bad'); return false; });
    }

    function removeTile(tile) {
        var next = tile.nextSibling;
        var id = tile.getAttribute('data-image-id');
        tile.remove();
        if (id) deletedIds.push(id);
        var file = newFiles.get(tile);
        if (file) newFiles.delete(tile);
        syncGallery(); refreshAll();
        var restore = function () {
            gallery.insertBefore(tile, next && next.parentNode === gallery ? next : null);
            if (id) deletedIds = deletedIds.filter(function (x) { return x !== id; });
            if (file) newFiles.set(tile, file);
            syncGallery(); refreshAll();
        };
        pushHistory({ custom: true, label: 'Quitar imagen', undo: restore, redo: function () { removeTile(tile); undoStack.pop(); } });
        status('Imagen quitada' + (IS_CREATE ? '' : ' (se borra al guardar)'), 'info', { actions: [{ label: 'Deshacer', onClick: function () { undo(); } }] });
    }

    /* Quitar varias de una vez (un solo paso de Deshacer). */
    function removeTiles(list) {
        if (!list.length) return;
        if (list.length === 1) { removeTile(list[0]); return; }
        var all = tiles();
        var recs = list.slice().sort(function (a, b) { return all.indexOf(a) - all.indexOf(b); }).map(function (t) {
            return { tile: t, idx: all.indexOf(t), id: t.getAttribute('data-image-id'), file: newFiles.get(t) };
        });
        var doRemove = function () {
            recs.forEach(function (r) {
                r.tile.remove();
                if (r.id && deletedIds.indexOf(r.id) < 0) deletedIds.push(r.id);
                if (r.file) newFiles.delete(r.tile);
            });
            syncGallery(); refreshAll();
        };
        var restore = function () {
            recs.forEach(function (r) {
                var cur = tiles();
                gallery.insertBefore(r.tile, cur[r.idx] || null);
                if (r.id) deletedIds = deletedIds.filter(function (x) { return x !== r.id; });
                if (r.file) newFiles.set(r.tile, r.file);
            });
            syncGallery(); refreshAll();
        };
        doRemove();
        pushHistory({ custom: true, label: 'Quitar imágenes', undo: restore, redo: doRemove });
        status(recs.length + ' imágenes quitadas' + (IS_CREATE ? '' : ' (se borran al guardar)'), 'info', { actions: [{ label: 'Deshacer', onClick: function () { undo(); } }] });
    }

    /* Mover la selección al inicio o al final conservando su orden relativo. */
    function moveSelection(where) {
        var list = tiles();
        var sel = list.filter(function (t) { return selected.indexOf(t) >= 0; });
        if (!sel.length) return;
        var prev = list.map(tileKey);
        var rest = list.filter(function (t) { return sel.indexOf(t) < 0; });
        var next = where === 'start' ? sel.concat(rest) : rest.concat(sel);
        if (next.map(tileKey).join(',') === prev.join(',')) { status(where === 'start' ? 'Ya están al inicio.' : 'Ya están al final.', 'info'); return; }
        next.forEach(function (t) { gallery.appendChild(t); });
        var nextKeys = next.map(tileKey);
        pushHistory({ custom: true, label: 'Mover imágenes', undo: function () { restoreOrderKeys(prev); }, redo: function () { restoreOrderKeys(nextKeys); } });
        afterReorder();
        status(sel.length === 1
            ? (where === 'start' ? 'Imagen movida al inicio: es la portada.' : 'Imagen movida al final.')
            : sel.length + (where === 'start' ? ' imágenes movidas al inicio.' : ' imágenes movidas al final.'), 'ok');
    }
    function restoreOrderKeys(keys) {
        var byKey = {};
        tiles().forEach(function (t) { byKey[tileKey(t)] = t; });
        keys.forEach(function (k) { if (byKey[k]) gallery.appendChild(byKey[k]); });
        afterReorder();
    }

    var newSeq = 0;
    /* Mosaico nuevo de la galería (archivo, imagen de la biblioteca o URL). */
    function makeTile() {
        var li = el('li', 'sapf-tile is-new');
        li.setAttribute('data-new', String(++newSeq));
        li.setAttribute('draggable', 'true');
        li.tabIndex = 0;
        li.innerHTML = '<span class="sapf-tile-media"><img alt=""><span class="sapf-tile-pos" data-img-pos></span><span class="sapf-tile-cover">Portada</span><span class="sapf-tile-newtag">Nueva</span></span>' +
            "<div class=\"sapf-tile-tools\"><button type=\"button\" data-img=\"left\" title=\"Mover a la izquierda\" aria-label=\"Mover a la izquierda\"><svg width=\"14\" height=\"14\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M19 12H5M12 19l-7-7 7-7\"/></svg></button><button type=\"button\" data-img=\"right\" title=\"Mover a la derecha\" aria-label=\"Mover a la derecha\"><svg width=\"14\" height=\"14\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M5 12h14M12 5l7 7-7 7\"/></svg></button><button type=\"button\" data-img=\"cover\" class=\"is-text\" title=\"Hacer portada\">Hacer portada</button><button type=\"button\" data-img=\"remove\" class=\"is-danger\" title=\"Quitar imagen\" aria-label=\"Quitar imagen\"><svg width=\"14\" height=\"14\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M3 6h18M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2\"/></svg></button></div>" +
            '<label class="sapf-tile-alt"><span>ALT</span><input type="text" maxlength="125" class="sapf-new-alt" placeholder="Describe la imagen">' +
            '<button type="button" class="sapf-link" data-alt-use-name>Usar nombre del producto</button></label>';
        return li;
    }

    /* Imágenes que no son archivo: {kind:'existing', id, url} (biblioteca, mismo archivo) o {kind:'url', url}. */
    function addRefs(refs) {
        if (!canTouchImages || IS_VIEW) { status('Toca «Editar» para agregar imágenes.', 'info'); return; }
        var n = 0;
        (refs || []).forEach(function (r) {
            var li = makeTile();
            var img = qs('img', li);
            img.alt = r.name || '';
            if (/^https:\/\//i.test(r.url || '') || /^\//.test(r.url || '')) img.src = r.url;
            var tag = qs('.sapf-tile-newtag', li);
            if (tag) tag.textContent = r.kind === 'url' ? 'URL' : 'Biblioteca';
            if (r.kind === 'url') li.title = r.url;
            gallery.appendChild(li);
            newFiles.set(li, r);
            n++;
        });
        if (!n) return;
        syncGallery(); refreshAll();
        status(n === 1 ? 'Imagen agregada al final · se liga al guardar' : n + ' imágenes agregadas al final · se ligan al guardar', 'ok');
    }

    /* «Elegir existente»: biblioteca de imágenes de otros productos (una por archivo, con en cuántos está). */
    function openImageLibrary() {
        if (!canTouchImages || IS_VIEW) { status('Toca «Editar» para agregar imágenes.', 'info'); return; }
        if (!C.imageLibraryUrl) return;
        var picked = {};
        var page = 1, term = '', seq = 0;
        var back = el('div', 'sapf-lib-back');
        back.innerHTML = '<div class="sapf-lib" role="dialog" aria-modal="true" aria-label="Elegir imagen existente">' +
            '<div class="sapf-lib-h"><strong>Elegir imagen existente</strong><span class="sapf-lib-sub">La misma imagen puede estar en varios productos: se liga el mismo archivo, no se duplica.</span></div>' +
            '<div class="sapf-lib-bar"><input type="search" class="sapf-lib-q" placeholder="Buscar por producto o SKU…" autocomplete="off" aria-label="Buscar imágenes"></div>' +
            '<div class="sapf-lib-grid" data-lib-grid></div>' +
            '<div class="sapf-lib-more"><button type="button" class="sapf-btn is-sm" data-lib-more hidden>Cargar más</button><span class="sapf-lib-msg" data-lib-msg></span></div>' +
            '<div class="sapf-lib-f"><span data-lib-count>Ninguna elegida</span><span class="sapf-lib-sp"></span>' +
            '<button type="button" class="sapf-btn" data-lib-cancel>Cancelar</button><button type="button" class="sapf-btn is-primary" data-lib-ok disabled>Agregar</button></div></div>';
        document.body.appendChild(back);
        var grid = qs('[data-lib-grid]', back), more = qs('[data-lib-more]', back), msg = qs('[data-lib-msg]', back);
        var okBtn = qs('[data-lib-ok]', back), cnt = qs('[data-lib-count]', back), q = qs('.sapf-lib-q', back);
        var close = function () { back.remove(); document.removeEventListener('keydown', onKey, true); };
        var onKey = function (e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } };
        document.addEventListener('keydown', onKey, true);
        var paintCount = function () {
            var n = Object.keys(picked).length;
            cnt.textContent = n ? n + (n === 1 ? ' imagen elegida' : ' imágenes elegidas') : 'Ninguna elegida';
            okBtn.disabled = !n;
            okBtn.textContent = n ? 'Agregar (' + n + ')' : 'Agregar';
        };
        var load = function (reset) {
            var my = ++seq;
            if (reset) { page = 1; grid.innerHTML = ''; }
            msg.textContent = 'Cargando…';
            more.hidden = true;
            var u = C.imageLibraryUrl + '?page=' + page + (term ? '&search=' + encodeURIComponent(term) : '');
            fetch(u, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (my !== seq) return;
                    (d.data || []).forEach(function (it) {
                        var b = el('button', 'sapf-lib-item');
                        b.type = 'button';
                        b.setAttribute('data-id', it.id);
                        b.title = (it.product_sku ? it.product_sku + ' · ' : '') + (it.product_name || '') + (it.used_count > 1 ? ' · en ' + it.used_count + ' productos' : '');
                        b.innerHTML = '<span class="sapf-lib-img"><img alt="" loading="lazy"></span><span class="sapf-lib-cap"></span><span class="sapf-lib-chk" aria-hidden="true">✓</span>';
                        qs('img', b).src = it.url || '';
                        qs('.sapf-lib-cap', b).textContent = (it.product_sku || '') + (it.used_count > 1 ? ' · ' + it.used_count + ' prod.' : '');
                        if (picked[it.id]) b.classList.add('is-on');
                        b.addEventListener('click', function () {
                            if (picked[it.id]) { delete picked[it.id]; b.classList.remove('is-on'); }
                            else { picked[it.id] = { kind: 'existing', id: it.id, url: it.url, name: it.product_name || '' }; b.classList.add('is-on'); }
                            paintCount();
                        });
                        grid.appendChild(b);
                    });
                    msg.textContent = grid.children.length ? '' : (term ? 'Sin imágenes para «' + term + '».' : 'Todavía no hay imágenes en otros productos.');
                    more.hidden = !d.has_more;
                    page = d.next_page || page + 1;
                })
                .catch(function () { if (my === seq) msg.textContent = 'No se pudo cargar la biblioteca.'; });
        };
        var tmr = null;
        q.addEventListener('input', function () { clearTimeout(tmr); tmr = setTimeout(function () { term = q.value.trim(); load(true); }, 300); });
        more.addEventListener('click', function () { load(false); });
        qs('[data-lib-cancel]', back).addEventListener('click', close);
        back.addEventListener('mousedown', function (e) { if (e.target === back) close(); });
        okBtn.addEventListener('click', function () {
            var list = Object.keys(picked).map(function (k) { return picked[k]; });
            close();
            addRefs(list);
        });
        paintCount();
        load(true);
        setTimeout(function () { q.focus(); }, 0);
    }

    function addFiles(fileList) {
        if (!canTouchImages || IS_VIEW) { status('Toca «Editar» para agregar imágenes.', 'info'); return; }
        var added = 0;
        var accepted = [];
        Array.prototype.forEach.call(fileList || [], function (f) {
            if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { status('«' + f.name + '» no es JPG, PNG ni WebP.', 'warn'); return; }
            if (f.size > C.imageMaxBytes) { status('«' + f.name + '» pesa más de 5 MB.', 'warn'); return; }
            var li = makeTile();
            qs('img', li).alt = f.name;
            accepted.push({ li: li, f: f });
            added++;
        });
        if (!added) return;
        /* Barra de avance por archivo mientras se lee en el equipo (la subida real va al guardar, con su propia barra). */
        var pending = accepted.length;
        status('Subiendo ' + pending + (pending === 1 ? ' imagen' : ' imágenes') + '…', 'info');
        accepted.forEach(function (a) {
            var ph = el('li', 'sapf-upload');
            ph.setAttribute('aria-live', 'polite');
            ph.innerHTML = '<span class="sapf-upload-box"><span class="sapf-upload-name"></span>' +
                '<span class="sapf-upload-track"><span class="sapf-upload-fill" data-up-fill></span></span>' +
                '<span class="sapf-upload-pct" data-up-pct>0 %</span></span>';
            qs('.sapf-upload-name', ph).textContent = 'Subiendo ' + a.f.name;
            gallery.appendChild(ph);
            var setPct = function (p) {
                p = Math.max(0, Math.min(100, Math.round(p)));
                qs('[data-up-fill]', ph).style.width = p + '%';
                qs('[data-up-pct]', ph).textContent = p + ' %';
            };
            var finish = function (dataUrl) {
                setPct(100);
                /* data: (la CSP del panel no permite blob: en img-src) */
                qs('img', a.li).src = dataUrl || '';
                gallery.insertBefore(a.li, ph);
                ph.remove();
                newFiles.set(a.li, a.f);
                pending--;
                syncGallery(); refreshAll();
                if (pending === 0) status(added === 1 ? 'Imagen agregada al final · se sube al guardar' : added + ' imágenes agregadas al final · se suben al guardar', 'ok');
            };
            if (typeof FileReader === 'undefined') { finish(); return; }
            var rd = new FileReader();
            rd.onprogress = function (e) { if (e.lengthComputable) setPct(e.loaded / e.total * 100); };
            rd.onloadend = function () { var u = typeof rd.result === 'string' ? rd.result : ''; setTimeout(function () { finish(u); }, 120); };
            rd.readAsDataURL(a.f);
        });
    }

    if (gallery) {
        /* Selección: clic en la imagen (no en sus botones ni en el ALT). */
        gallery.addEventListener('click', function (e) {
            if (e.target.closest('button, input, label, a')) return;
            var t = e.target.closest('.sapf-tile');
            if (!t || !canTouchImages) return;
            selectTile(t, e);
        });
        var selBar = qs('#sapfImgSel');
        if (selBar) selBar.addEventListener('click', function (e) {
            var b = e.target.closest('[data-imgsel]');
            if (!b) return;
            var a = b.getAttribute('data-imgsel');
            if (a === 'clear') { clearSelection(); return; }
            if (!canTouchImages) { status('No tienes permiso para cambiar las imágenes.', 'warn'); return; }
            if (a === 'start' || a === 'end') moveSelection(a);
            else if (a === 'remove') {
                if (IS_VIEW) { status('Toca «Editar» para quitar imágenes.', 'info'); return; }
                var list = selected.slice(); clearSelection(); removeTiles(list);
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && selected.length && !e.defaultPrevented) clearSelection();
        });
        var orderNote = qs('#sapfOrderNote');
        if (orderNote) orderNote.addEventListener('click', function (e) { if (e.target.closest('[data-order-save]')) save({}); });

        gallery.addEventListener('click', function (e) {
            var b = e.target.closest('[data-img]');
            var useName = e.target.closest('[data-alt-use-name]');
            var tile = e.target.closest('.sapf-tile');
            if (useName && tile && !IS_VIEW) {
                var inp = qs('input', useName.parentNode);
                var prev = inp.value;
                inp.value = (nameInput && nameInput.value) || C.productName || '';
                inp.dispatchEvent(new Event('input', { bubbles: true }));
                if (inp.hasAttribute('data-track')) { /* ya quedó en el historial por el evento input */ } else { pushHistory({ el: inp, prev: prev, next: inp.value, label: 'ALT' }); }
                return;
            }
            if (!b || !tile) return;
            if (!canTouchImages) { status('No tienes permiso para cambiar las imágenes.', 'warn'); return; }
            var idx = tiles().indexOf(tile);
            var action = b.getAttribute('data-img');
            if (action === 'left') moveTile(tile, idx - 1);
            else if (action === 'right') moveTile(tile, idx + 1);
            else if (action === 'cover') { moveTile(tile, 0); status('Ahora es la portada.', 'ok'); }
            else if (action === 'remove') {
                if (IS_VIEW) { status('Toca «Editar» para quitar imágenes.', 'info'); return; }
                removeTile(tile);
            }
        });

        /* Arrastrar con mouse (HTML5). */
        var dragTile = null;
        gallery.addEventListener('dragstart', function (e) {
            var t = e.target.closest('.sapf-tile');
            if (!t || !canTouchImages) { e.preventDefault(); return; }
            dragTile = t; t.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', 'img'); } catch (x) { /* IE */ }
        });
        gallery.addEventListener('dragover', function (e) {
            if (!dragTile) return;
            e.preventDefault();
            var over = e.target.closest('.sapf-tile');
            if (!over || over === dragTile) return;
            var rect = over.getBoundingClientRect();
            var after = (e.clientX - rect.left) > rect.width / 2;
            gallery.insertBefore(dragTile, after ? over.nextSibling : over);
        });
        gallery.addEventListener('dragend', function () {
            if (!dragTile) return;
            dragTile.classList.remove('is-dragging');
            var t = dragTile; dragTile = null;
            if (orderKey() !== lastOrderForHistory) {
                var prevOrder = lastOrderForHistory.split(',');
                pushHistory({ custom: true, label: 'Mover imagen', undo: function () { restoreOrder(prevOrder); }, redo: function () {} });
            }
            lastOrderForHistory = orderKey();
            afterReorder();
            t.focus();
        });
        var lastOrderForHistory = orderKey();
        function restoreOrder(keys) {
            var byKey = {};
            tiles().forEach(function (t) { byKey[t.getAttribute('data-image-id') || ('n' + t.getAttribute('data-new'))] = t; });
            keys.forEach(function (k) { if (byKey[k]) gallery.appendChild(byKey[k]); });
            lastOrderForHistory = orderKey();
            afterReorder();
        }

        /* Teclado: Espacio toma, flechas mueven, Espacio suelta; Supr quita. */
        var grabbed = null;
        gallery.addEventListener('keydown', function (e) {
            var t = e.target.classList && e.target.classList.contains('sapf-tile') ? e.target : null;
            if (!t || !canTouchImages) return;
            var idx = tiles().indexOf(t);
            if (e.key === ' ') {
                e.preventDefault();
                grabbed = grabbed === t ? null : t;
                t.classList.toggle('is-grabbed', grabbed === t);
                status(grabbed ? 'Imagen tomada: muévela con las flechas y suéltala con Espacio.' : 'Imagen soltada.', 'info');
            } else if (grabbed === t && (e.key === 'ArrowLeft' || e.key === 'ArrowUp')) {
                e.preventDefault(); moveTile(t, idx - 1); t.focus();
            } else if (grabbed === t && (e.key === 'ArrowRight' || e.key === 'ArrowDown')) {
                e.preventDefault(); moveTile(t, idx + 1); t.focus();
            } else if (e.key === 'Delete' && !IS_VIEW) {
                e.preventDefault(); e.stopPropagation();
                if (selected.length > 1 && selected.indexOf(t) >= 0) { var ls = selected.slice(); clearSelection(); removeTiles(ls); } else removeTile(t);
            }
        });

        /* Celular: mantener presionado 0.4 s para tomar y arrastrar. */
        var lp = { timer: null, tile: null, active: false, startOrder: '' };
        gallery.addEventListener('pointerdown', function (e) {
            if (e.pointerType !== 'touch' || !canTouchImages) return;
            var t = e.target.closest('.sapf-tile');
            if (!t || e.target.closest('button, input')) return;
            lp.tile = t;
            lp.timer = setTimeout(function () {
                lp.active = true; lp.startOrder = orderKey();
                t.classList.add('is-dragging');
                if (navigator.vibrate) navigator.vibrate(20);
            }, 420);
        });
        gallery.addEventListener('pointermove', function (e) {
            if (!lp.tile) return;
            if (!lp.active) { clearTimeout(lp.timer); lp.tile = null; return; }
            e.preventDefault();
            var under = document.elementFromPoint(e.clientX, e.clientY);
            var over = under && under.closest('.sapf-tile');
            if (over && over !== lp.tile && over.parentNode === gallery) {
                var rect = over.getBoundingClientRect();
                gallery.insertBefore(lp.tile, (e.clientX - rect.left) > rect.width / 2 ? over.nextSibling : over);
            }
        }, { passive: false });
        var endLp = function () {
            clearTimeout(lp.timer);
            if (lp.active && lp.tile) {
                lp.tile.classList.remove('is-dragging');
                if (orderKey() !== lp.startOrder) {
                    var prevOrder = lp.startOrder.split(',');
                    pushHistory({ custom: true, label: 'Mover imagen', undo: function () { restoreOrder(prevOrder); }, redo: function () {} });
                    afterReorder();
                }
            }
            lp = { timer: null, tile: null, active: false, startOrder: '' };
        };
        gallery.addEventListener('pointerup', endLp);
        gallery.addEventListener('pointercancel', endLp);
        gallery.addEventListener('touchmove', function (e) { if (lp.active) e.preventDefault(); }, { passive: false });
    }

    var drop = qs('#sapfDropzone');
    var picker = qs('#sapfImageInput');
    var pickBtn = qs('#sapfPickImages');
    if (pickBtn && picker) pickBtn.addEventListener('click', function () { if (IS_VIEW) { status('Toca «Editar» para agregar imágenes.', 'info'); return; } picker.click(); });
    if (picker) picker.addEventListener('change', function () { addFiles(picker.files); picker.value = ''; });
    var exBtn = qs('#sapfPickExisting');
    if (exBtn) exBtn.addEventListener('click', openImageLibrary);
    // «Desde URL»: la imagen se descarga en el servidor al guardar (solo direcciones públicas, máx. 8 MB).
    var urlBtn = qs('#sapfPickUrl'), urlRow = qs('#sapfUrlRow'), urlIn = qs('#sapfUrlInput');
    if (urlBtn && urlRow && urlIn) {
        var urlAdd = function () {
            var v = urlIn.value.trim();
            if (!/^https?:\/\/[^\s]+\.[^\s]+/i.test(v)) { status('Escribe una URL completa que empiece con https://', 'warn'); urlIn.focus(); return; }
            addRefs([{ kind: 'url', url: v, name: v.split('/').pop() }]);
            urlIn.value = ''; urlRow.hidden = true; urlBtn.focus();
        };
        urlBtn.addEventListener('click', function () {
            if (!canTouchImages || IS_VIEW) { status('Toca «Editar» para agregar imágenes.', 'info'); return; }
            urlRow.hidden = !urlRow.hidden;
            if (!urlRow.hidden) urlIn.focus();
        });
        qs('#sapfUrlAdd').addEventListener('click', urlAdd);
        qs('#sapfUrlCancel').addEventListener('click', function () { urlIn.value = ''; urlRow.hidden = true; });
        urlIn.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); urlAdd(); }
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); urlIn.value = ''; urlRow.hidden = true; }
        });
    }
    [drop, qs('#sapfHeadPhoto')].forEach(function (zone) {
        if (!zone) return;
        zone.addEventListener('dragover', function (e) {
            if (!e.dataTransfer || Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') < 0) return;
            e.preventDefault(); zone.classList.add('is-over');
        });
        zone.addEventListener('dragleave', function () { zone.classList.remove('is-over'); });
        zone.addEventListener('drop', function (e) {
            if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files.length) return;
            e.preventDefault(); zone.classList.remove('is-over');
            addFiles(e.dataTransfer.files);
        });
    });
    var headPhoto = qs('#sapfHeadPhoto');
    if (headPhoto) {
        headPhoto.addEventListener('click', function () { showTab('imagenes'); });
        headPhoto.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); showTab('imagenes'); } });
    }
    document.addEventListener('paste', function (e) {
        if (IS_VIEW) return;
        var panel = qs('[data-sap-tab-panel="imagenes"]');
        if (!panel || panel.hidden) return;
        var files = [];
        Array.prototype.forEach.call((e.clipboardData && e.clipboardData.items) || [], function (it) {
            if (it.kind === 'file') { var f = it.getAsFile(); if (f) files.push(f); }
        });
        if (files.length) { e.preventDefault(); addFiles(files); }
    });

    /* ───────────── proveedores (se guardan al momento) ───────────── */
    var supBox = qs('#sapfSuppliers');
    function supFetch(url, method, body) {
        return fetch(url, {
            method: method, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': C.csrf },
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (d) {
                if (!r.ok || d.success === false) {
                    var msg = d.message || 'No se pudo guardar el proveedor.';
                    if (d.errors) msg = Object.keys(d.errors).map(function (k) { return d.errors[k][0]; }).join(' ');
                    throw new Error(msg);
                }
                return d;
            });
        });
    }
    if (supBox) {
        var supEditable = MODE === 'editar' && C.canEdit;
        if (!supEditable) qsa('input', supBox).forEach(function (i) { i.disabled = true; });
        var supTable = qs('#sapfSupplierTable tbody', supBox);
        var rowPayload = function (tr) {
            var v = function (k) { var i = qs('[data-sup="' + k + '"]', tr); return i ? i : null; };
            var p = { sku: v('sku').value || null, lead_time_days: v('lead_time_days').value || null, is_primary: v('is_primary').checked ? 1 : 0 };
            if (!v('cost').disabled) p.cost = v('cost').value || null;
            return p;
        };
        supTable.addEventListener('change', function (e) {
            if (!supEditable) return;
            var tr = e.target.closest('tr[data-pivot-id]');
            if (!tr) return;
            supFetch(C.supplierBaseUrl + '/' + tr.getAttribute('data-pivot-id'), 'PUT', rowPayload(tr))
                .then(function () { status('Proveedor actualizado · ' + hhmm(), 'ok'); })
                .catch(function (err) { status(err.message, 'bad'); });
        });
        supTable.addEventListener('click', function (e) {
            var b = e.target.closest('[data-sup-remove]');
            if (!b || !supEditable) return;
            var tr = b.closest('tr');
            confirmBox({ title: '¿Quitar este proveedor?', message: 'Se quita el vínculo con el producto; el proveedor no se borra.', confirmLabel: 'Quitar', danger: true })
                .then(function (ok) {
                    if (!ok) return;
                    supFetch(C.supplierBaseUrl + '/' + tr.getAttribute('data-pivot-id'), 'DELETE')
                        .then(function () { tr.remove(); status('Proveedor quitado.', 'ok'); })
                        .catch(function (err) { status(err.message, 'bad'); });
                });
        });
        var addBtn = qs('#sapfSupplierAdd');
        if (addBtn) addBtn.addEventListener('click', function () {
            if (!supEditable) { status('Toca «Editar» para agregar proveedores.', 'info'); return; }
            f4Open({
                title: 'Agregar proveedor', entity: 'suppliers', multi: false, allowCreate: true,
                onSelect: function (rows) {
                    if (!rows || !rows[0]) return;
                    supFetch(C.supplierStoreUrl, 'POST', { supplier_id: rows[0].id, product_id: C.productId, is_primary: supTable.querySelector('tr[data-pivot-id]') ? 0 : 1 })
                        .then(function (d) {
                            var empty = qs('tr[data-empty]', supTable); if (empty) empty.remove();
                            var p = d.pivot || {};
                            var tr = el('tr'); tr.setAttribute('data-pivot-id', p.id);
                            tr.innerHTML = '<td></td><td><input type="text" maxlength="100" data-sup="sku"></td>' +
                                '<td class="num"><input type="text" inputmode="decimal" data-sup="cost"' + (C.canSeeCosts ? '' : ' disabled') + '></td>' +
                                '<td class="num"><input type="text" inputmode="numeric" data-sup="lead_time_days"></td>' +
                                '<td><input type="radio" name="sapf_primary_supplier" data-sup="is_primary"' + (p.is_primary ? ' checked' : '') + '></td>' +
                                '<td><button type="button" class="sapf-link is-danger" data-sup-remove>Quitar</button></td>';
                            tr.firstChild.textContent = rows[0].label || rows[0].name || ('Proveedor ' + rows[0].id);
                            supTable.appendChild(tr);
                            status('Proveedor vinculado.', 'ok');
                        })
                        .catch(function (err) { status(err.message, 'bad'); });
                },
            });
        });
    }

    /* ───────────── «Empezar desde otro producto» ───────────── */
    var fromBtn = qs('#sapfFromProduct');
    if (fromBtn) fromBtn.addEventListener('click', function () {
        var go = function (id) { window.location.href = C.createUrl + '?from=' + encodeURIComponent(id); };
        f4Open({
            title: 'Producto origen', entity: 'products', multi: false,
            onSelect: function (rows) {
                if (!rows || !rows[0]) return;
                if (isDirty()) {
                    confirmBox({ title: '¿Usar este producto como plantilla?', message: 'Se recarga el formulario con sus datos y pierdes lo que escribiste.', confirmLabel: 'Copiar datos' })
                        .then(function (ok) { if (ok) { var S = sap(); if (S.dirty && S.dirty.set) S.dirty.set(false); go(rows[0].id); } });
                } else go(rows[0].id);
            },
        });
    });

    /* ───────────── editor de descripción (barra sencilla sobre el textarea) ───────────── */
    qsa('[data-rte-for]').forEach(function (bar) {
        var ta = document.getElementById(bar.getAttribute('data-rte-for'));
        if (!ta) return;
        bar.addEventListener('click', function (e) {
            var b = e.target.closest('[data-rte]');
            if (!b || IS_VIEW) return;
            var kind = b.getAttribute('data-rte');
            var s = ta.selectionStart, en = ta.selectionEnd, sel = ta.value.slice(s, en);
            var ins = sel;
            if (kind === 'b') ins = '<strong>' + (sel || 'texto') + '</strong>';
            else if (kind === 'i') ins = '<em>' + (sel || 'texto') + '</em>';
            else if (kind === 'ul') ins = '<ul>\n' + (sel || 'elemento').split(/\n/).map(function (l) { return '  <li>' + l + '</li>'; }).join('\n') + '\n</ul>';
            else if (kind === 'a') { var url = window.prompt('Dirección del enlace (https://…)'); if (!url) return; ins = '<a href="' + url.replace(/"/g, '') + '">' + (sel || url) + '</a>'; }
            else if (kind === 'var') { var v = window.prompt('Variable: marca, modelo, sku, nombre…', 'marca'); if (!v) return; ins = '{' + v.replace(/[{}\s]/g, '') + '}'; }
            ta.setRangeText(ins, s, en, 'end');
            ta.dispatchEvent(new Event('input', { bubbles: true }));
            ta.focus();
        });
    });

    /* ───────────── errores y validación ───────────── */
    var errors = []; // [{wrapper, tab, message}]
    var errorCursor = 0;

    function setFieldError(wrapper, message) {
        if (!wrapper) return;
        wrapper.classList.add('has-error');
        var box = qs(':scope > .sapf-error', wrapper);
        if (!box) { box = el('p', 'sapf-error'); wrapper.appendChild(box); }
        box.textContent = message;
        box.hidden = false;
        qsa('input:not([type="hidden"]), textarea, select', wrapper).forEach(function (i) { i.setAttribute('aria-invalid', 'true'); });
    }
    function clearFieldError(wrapper) {
        if (!wrapper || !wrapper.classList.contains('has-error')) return;
        wrapper.classList.remove('has-error');
        var box = qs(':scope > .sapf-error', wrapper);
        if (box) box.hidden = true;
        qsa('[aria-invalid]', wrapper).forEach(function (i) { i.removeAttribute('aria-invalid'); });
        errors = errors.filter(function (e) { return e.wrapper !== wrapper; });
        renderErrorBadges();
        if (!errors.length && qs('#sapfBanner').getAttribute('data-kind') === 'errors') {
            hideBanner();
            status('Errores corregidos: presiona Guardar.', 'ok');
        }
    }
    function tabOf(wrapper) {
        if (!wrapper) return 'informacion';
        var t = wrapper.getAttribute('data-tab');
        if (t) return t;
        var p = wrapper.closest('[data-sap-tab-panel]');
        return p ? p.getAttribute('data-sap-tab-panel') : 'informacion';
    }
    function renderErrorBadges() {
        var count = {};
        errors.forEach(function (e) { count[e.tab] = (count[e.tab] || 0) + 1; });
        Object.keys(C.tabs || {}).forEach(function (k) {
            if (count[k]) tabBadge(k, { type: 'error', value: count[k] });
        });
        refreshProgress();
    }

    function focusField(wrapper, input) {
        if (!wrapper) return;
        showTab(tabOf(wrapper));
        setTimeout(function () {
            wrapper.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var target = input || qs('input:not([type="hidden"]):not([disabled]), textarea, select, button', wrapper);
            if (target) { try { target.focus({ preventScroll: true }); } catch (x) { target.focus(); } }
            wrapper.classList.remove('is-flash'); void wrapper.offsetWidth; wrapper.classList.add('is-flash');
            setTimeout(function () { wrapper.classList.remove('is-flash'); }, 1600);
        }, 60);
    }
    function goToError(next) {
        if (!errors.length) return;
        if (next) errorCursor = (errorCursor + 1) % errors.length;
        var e = errors[errorCursor] || errors[0];
        focusField(e.wrapper);
    }

    function showBanner(kind, html, buttons) {
        var b = qs('#sapfBanner');
        b.innerHTML = '';
        b.setAttribute('data-kind', kind);
        var tone = kind === 'errors' || kind === 'conflict' ? 'bad' : (kind === 'ok' ? 'ok' : 'info');
        b.className = 'sapf-banner is-' + tone;
        var ICO = {
            bad: '<path d="M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>',
            ok: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
            info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>'
        };
        var ic = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        ic.setAttribute('width', '16'); ic.setAttribute('height', '16'); ic.setAttribute('viewBox', '0 0 24 24');
        ic.setAttribute('fill', 'none'); ic.setAttribute('stroke', 'currentColor'); ic.setAttribute('stroke-width', '2');
        ic.setAttribute('stroke-linecap', 'round'); ic.setAttribute('stroke-linejoin', 'round'); ic.setAttribute('aria-hidden', 'true');
        ic.innerHTML = ICO[tone]; b.appendChild(ic);
        var p = el('p'); p.innerHTML = html; b.appendChild(p);
        (buttons || []).forEach(function (btn) {
            var x = el('button', 'sapf-btn' + (btn.primary ? ' is-primary' : ''), btn.label);
            x.type = 'button'; x.addEventListener('click', btn.onClick); b.appendChild(x);
        });
        b.hidden = false;
    }
    function hideBanner() { var b = qs('#sapfBanner'); b.hidden = true; b.removeAttribute('data-kind'); }
    function escapeHtml(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    function presentErrors(list) {
        errors = list;
        errorCursor = 0;
        list.forEach(function (e) { setFieldError(e.wrapper, e.message); });
        renderErrorBadges();
        var tabsWith = [];
        list.forEach(function (e) { var l = tabLabel(e.tab); if (tabsWith.indexOf(l) < 0) tabsWith.push(l); });
        var html = list.length === 1
            ? '<strong>No se guardó:</strong> 1 error en ' + escapeHtml(tabsWith[0]) + ' — ' + escapeHtml(list[0].message)
            : '<strong>No se guardó:</strong> ' + list.length + ' errores en ' + escapeHtml(joinEs(tabsWith)) + '. Guardar revisa todas las pestañas.';
        var buttons = [{ label: 'Ir al error →', primary: true, onClick: function () { goToError(false); } }];
        if (list.length > 1) buttons.push({ label: 'Siguiente error', onClick: function () { goToError(true); } });
        showBanner('errors', html, buttons);
        status(list.length === 1 ? 'No se guardó: 1 error' : 'No se guardó: ' + list.length + ' errores', 'bad', {
            actions: [{ label: 'Ir al error →', onClick: function () { goToError(false); } }],
        });
    }

    function clientValidate(draft) {
        var list = [];
        var add = function (field, msg) {
            var w = qs('#fld-' + field) || qs('[data-field="' + field + '"]');
            if (w) list.push({ wrapper: w, tab: tabOf(w), message: msg });
        };
        if (!nameInput || !nameInput.value.trim()) add('name', 'Escribe el nombre del producto.');
        if (C.hasMaterialTypes && !draft && f4Wrap('material_type_id') && !f4Value('material_type_id')) add('material_type_id', 'Elige el tipo de material.');
        if (!f4Value('brand_id')) add('brand_id', 'Elige la marca.');
        if (!f4Value('category_id')) add('category_id', 'Elige la categoría principal.');
        // Crear (diseño ProductoCrear): portada, título SEO y meta descripción son obligatorios; ni el borrador ni el alta
        // desde Cotizaciones (C.mediaSeoOptional) los piden.
        if (IS_CREATE && !draft && !C.mediaSeoOptional) {
            if (!qsa('#sapfGallery > li').length) add('images', 'Sube al menos una imagen; la primera es la portada.');
            if (seoTitle && !seoTitle.value.trim()) add('seo_title', 'Escribe el título SEO.');
            if (seoDesc && !seoDesc.value.trim()) add('seo_description', 'Escribe la meta descripción.');
        }
        if (slugInput && slugInput.value && slugState.checked === slugInput.value.trim() && !slugState.available && slugState.usedBy) {
            add('slug', 'Este slug ya lo usa «' + slugState.usedBy.name + '»; usa uno distinto.');
        }
        var price = qs('#sapfPrice');
        if (!price.value.trim()) add('price', 'Escribe el precio de venta.');
        else if (isNaN(parseMoney(price.value))) add('price', 'El precio debe ser un número, sin letras.');
        var cost = qs('#sapfCost');
        if (cost && !draft) {
            if (!cost.value.trim()) add('cost', 'Escribe el costo del artículo.');
            else if (isNaN(parseMoney(cost.value))) add('cost', 'El costo debe ser un número.');
        } else if (cost && cost.value.trim() && isNaN(parseMoney(cost.value))) add('cost', 'El costo debe ser un número.');
        [['compare_price', 'El precio de comparación debe ser un número.'], ['shipping_cost', 'El envío adicional debe ser un número.'], ['free_shipping_threshold', 'El monto de envío gratis debe ser un número.']]
            .forEach(function (p) {
                var i = qs('[name="' + p[0] + '"]', form);
                if (i && i.value.trim() && isNaN(parseMoney(i.value))) add(p[0], p[1]);
            });
        var stock = qs('#sapfStock');
        if (stock) {
            var sv = stock.value.trim();
            if (sv === '' && stockRequired() && !draft) add('stock', IS_CREATE ? 'Escribe la existencia inicial (puede ser 0).' : 'Escribe la existencia (puede ser 0).');
            else if (sv !== '' && !/^\d+$/.test(sv)) add('stock', 'La existencia debe ser un número entero (0 o más).');
        }
        var reorder = qs('#sapfReorder');
        if (reorder && reorder.value.trim() && !/^\d+$/.test(reorder.value.trim())) add('reorder_point', 'El punto de reorden debe ser un número entero.');
        ['weight', 'height', 'width', 'length'].forEach(function (d) {
            var i = qs('[name="' + d + '"]', form);
            if (i && i.value.trim() && !/^\d+(\.\d+)?$/.test(i.value.trim())) add(d, 'Escribe un número (usa punto decimal).');
        });
        if (seoTitle && seoTitle.value.length > 60) add('seo_title', 'El título SEO tiene ' + seoTitle.value.length + ' caracteres; máximo 60.');
        var og = qs('#sapfOgImage');
        if (og && og.value.trim() && !/^https?:\/\//i.test(og.value.trim())) add('og_image', 'Escribe una dirección que empiece con https://');
        var cu = qs('#sapfCanonicalUrl');
        if (cu && canonCheck && !canonCheck.checked && cu.value.trim() && !/^https?:\/\//i.test(cu.value.trim())) add('canonical_url', 'Escribe una dirección que empiece con https://');
        return list;
    }

    var FIELD_ALIASES = {
        images: 'images', image_alts: 'images', existing_alts: 'images', delete_images: 'images',
        image_source_order: 'images', image_urls: 'images', existing_image_ids: 'images',
        spec_value: 'spec_key', faq_items: 'faq_items', tags: 'tags', tags_list: 'tags',
        additional_category_ids: 'additional_category_ids', expected_updated_at: 'name',
    };
    function mapServerErrors(errs) {
        var list = [];
        var unknown = [];
        Object.keys(errs || {}).forEach(function (key) {
            var base = key.split('.')[0];
            var field = FIELD_ALIASES[base] || base;
            var w = qs('#fld-' + field) || qs('[data-field="' + field + '"]');
            var msg = (errs[key] && errs[key][0]) || 'Revisa este campo.';
            if (w) {
                if (!list.some(function (e) { return e.wrapper === w; })) list.push({ wrapper: w, tab: tabOf(w), message: msg });
            } else unknown.push(msg);
        });
        if (unknown.length) {
            var w0 = qs('#fld-name');
            list.push({ wrapper: w0, tab: 'informacion', message: unknown.join(' ') });
        }
        return list;
    }

    /* ───────────── avance y lista de obligatorios ───────────── */
    var SECTIONS = [
        { tab: 'informacion', check: function () {
            var miss = [];
            if (!nameInput || !nameInput.value.trim()) miss.push('Nombre');
            if (C.hasMaterialTypes && f4Wrap('material_type_id') && !f4Value('material_type_id')) miss.push('Tipo de material');
            if (!f4Value('brand_id')) miss.push('Marca');
            if (!f4Value('category_id')) miss.push('Categoría');
            return miss;
        } },
        { tab: 'imagenes', soft: true, check: function () { return imageCount() ? [] : ['Al menos una imagen']; } },
        { tab: 'precio', check: function () {
            var miss = [];
            if (isNaN(parseMoney((qs('#sapfPrice') || {}).value))) miss.push('Precio');
            var cost = qs('#sapfCost');
            if (cost && isNaN(parseMoney(cost.value))) miss.push('Costo');
            var st = qs('#sapfStock');
            if (st && stockRequired() && st.value.trim() === '') miss.push('Existencia');
            return miss;
        } },
        { tab: 'organizacion', soft: true, check: function () {
            var miss = [];
            if (seoTitle && !seoTitle.value.trim()) miss.push('Título SEO');
            if (seoDesc && !seoDesc.value.trim()) miss.push('Meta descripción');
            return miss;
        } },
        { tab: 'especificaciones', soft: true, check: function () {
            var miss = (currentTypeCode() === 'DIEN' || qsa('.sapf-spec', specBody).length) ? [] : ['Especificaciones'];
            return miss.concat(typeof requiredSpecMissing === 'function' ? requiredSpecMissing() : []);
        } },
    ];
    // Desde Cotizaciones, imágenes y SEO son opcionales: no cuentan en el avance ni marcan pendiente.
    if (C.mediaSeoOptional) SECTIONS = SECTIONS.filter(function (s) { return s.tab !== 'imagenes' && s.tab !== 'organizacion'; });
    function refreshProgress() {
        var done = 0;
        var list = qs('#sapfChecklist');
        if (list) list.innerHTML = '';
        var segs = qsa('#sapfProgress .sapf-progress-bar span');
        SECTIONS.forEach(function (s, i) {
            var miss = s.check();
            var hasErr = errors.some(function (e) { return e.tab === s.tab; });
            if (!miss.length) done++;
            if (segs[i]) segs[i].className = hasErr ? 'is-bad' : (!miss.length ? 'is-ok' : '');
            if (!hasErr) tabBadge(s.tab, miss.length ? { type: 'pending', value: miss.join(', ') } : { type: 'ok' });
            if (list) {
                /* Renglón del diseño: ícono (palomita / punto), nombre de la sección, qué falta y flecha. */
                var li = el('li', miss.length ? (hasErr ? 'is-error' : (s.soft ? 'is-soft' : 'is-pending')) : 'is-ok');
                var a = el('button', 'sapf-check-row');
                a.type = 'button';
                if (s.tab === currentTabKey()) a.classList.add('is-current');
                a.innerHTML = (miss.length
                    ? '<span class="sapf-check-ico"><span class="sapf-check-dot"></span></span>'
                    : '<span class="sapf-check-ico is-ok"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>')
                    + '<span class="sapf-check-txt"><span class="sapf-check-n"></span><span class="sapf-check-d"></span></span>'
                    + '<svg class="sapf-check-go" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>';
                qs('.sapf-check-n', a).textContent = tabLabel(s.tab);
                qs('.sapf-check-d', a).textContent = miss.length ? 'Falta: ' + miss.join(', ') + (s.soft ? ' (aviso)' : '') : 'Completa';
                a.addEventListener('click', function () { showTab(s.tab); });
                li.appendChild(a);
                list.appendChild(li);
            }
        });
        if (list && IS_CREATE) {
            var sName = f4Display('primary_supplier_id');
            var sSku = f4Value('primary_supplier_sku');
            var supLi = el('li', 'is-optional ' + (!sName ? 'is-none' : (!sSku ? 'is-warn' : 'is-ok')));
            var sb = el('button', 'sapf-check-row is-opt');
            sb.type = 'button';
            sb.innerHTML = '<span class="sapf-check-ico"><span class="sapf-check-ring"></span></span>'
                + '<span class="sapf-check-txt"><span class="sapf-check-n">Proveedor <span class="sapf-opt">opcional</span></span><span class="sapf-check-d"></span></span>';
            qs('.sapf-check-d', sb).textContent = !sName ? 'Sin proveedor · se puede asignar después' : (!sSku ? 'Falta el SKU del proveedor · puedes agregarlo después' : 'Con proveedor y SKU del proveedor');
            sb.addEventListener('click', function () { var w = qs('#fld-primary_supplier_id'); if (w) focusField(w); });
            supLi.appendChild(sb);
            list.appendChild(supLi);
        }
        var hard = SECTIONS.filter(function (s) { return !s.soft; }).reduce(function (n, s) { return n + s.check().length; }, 0);
        var nDone = qs('#sapfProgressDone');
        if (nDone) nDone.textContent = done + ' de ' + SECTIONS.length;
        var right = qs('#sapfProgressRight');
        if (right) {
            right.textContent = !hard ? 'Listo para guardar' : (hard === 1 ? 'Falta 1 campo' : 'Faltan ' + hard + ' campos');
            right.classList.toggle('is-ok', !hard);
        }
        var cnt = qs('#sapfChecklistCount');
        if (cnt) { cnt.textContent = done + ' de ' + SECTIONS.length + ' completas'; cnt.classList.toggle('is-ok', done === SECTIONS.length); }
    }

    /* ───────────── pestaña Borrador: cambios sin guardar ───────────── */
    function renderDiff() {
        var table = qs('#sapfDiffTable');
        if (!table) return;
        var body = qs('tbody', table);
        var list = changedFields();
        body.innerHTML = '';
        list.forEach(function (c) {
            var tr = el('tr');
            var fmtV = function (v) { return v === true ? 'Sí' : (v === false ? 'No' : (String(v || '').length > 80 ? String(v).slice(0, 80) + '…' : (v || '—'))); };
            tr.appendChild(el('td', '', fieldLabel(c.wrapper) || 'Campo'));
            tr.appendChild(el('td', 'sapf-muted', fmtV(c.before)));
            tr.appendChild(el('td', '', fmtV(c.after)));
            var td = el('td'); var go = el('button', 'sapf-link', tabLabel(tabOf(c.wrapper)) + ' →');
            go.type = 'button'; go.addEventListener('click', function () { focusField(c.wrapper); });
            td.appendChild(go); tr.appendChild(td);
            body.appendChild(tr);
        });
        var extra = [];
        if (extraDirty.images) extra.push(['Imágenes', 'Galería modificada', 'imagenes']);
        if (extraDirty.docs) extra.push(['Documentos', 'Archivos nuevos', 'especificaciones']);
        if (specsDirty) extra.push(['Especificaciones', 'Filas agregadas o quitadas', 'especificaciones']);
        if (faqsDirty) extra.push(['Preguntas frecuentes', 'Filas agregadas o quitadas', 'organizacion']);
        extra.forEach(function (x) {
            var tr = el('tr');
            tr.appendChild(el('td', '', x[0])); tr.appendChild(el('td', 'sapf-muted', '—')); tr.appendChild(el('td', '', x[1]));
            tr.appendChild(el('td', '', tabLabel(x[2]))); body.appendChild(tr);
        });
        var n = list.length + extra.length;
        var c2 = qs('#sapfDiffCount'); if (c2) c2.textContent = n;
        var e = qs('#sapfDiffEmpty'); if (e) e.hidden = n > 0;
        var dn = (C.draft && C.draft.rows) ? C.draft.rows.length : 0;
        tabBadge('borrador', n ? { type: 'count', value: n } : (dn ? { type: 'pending', value: 'Borrador · ' + dn } : null));
    }

    function refreshAll() {
        syncTypeSuggestion();
        syncAvailability();
        syncStockRule();
        syncHeadStatus();
        syncCurrency();
        syncCounters();
        syncGooglePreview();
        syncCanonical();
        renderMargin();
        refreshProgress();
        refreshDirty();
    }
    if (canonCheck) canonCheck.addEventListener('change', syncCanonical);

    /* ───────────── guardar ───────────── */
    var saving = false;

    function buildFormData(opts) {
        var fd = new FormData(form);
        // Casillas: siempre 0/1 explícito (update() toma la ausencia como el valor por omisión).
        qsa('input[data-bool]', form).forEach(function (i) { fd.delete(i.name); fd.append(i.name, i.checked ? '1' : '0'); });
        // publish_on_website deshabilitado cuando el producto está inactivo: viaja igual.
        var web = qs('input[name="publish_on_website"]');
        if (web && web.disabled) { fd.delete('publish_on_website'); fd.append('publish_on_website', web.checked ? '1' : '0'); }
        if (opts && opts.draft) { fd.delete('is_active'); fd.append('is_active', '0'); }

        // Etiquetas → JSON en «tags».
        fd.delete('tags_list[]'); fd.delete('tags_list'); fd.delete('tags_list_present');
        fd.delete('tags');
        var tags = f4Values('tags_list');
        fd.append('tags', tags.length ? JSON.stringify(tags) : '');

        // Especificaciones: valor + unidad en spec_value[].
        fd.delete('spec_key[]'); fd.delete('spec_value[]');
        qsa('.sapf-spec', specBody).forEach(function (tr) {
            var k = qs('input[name="spec_key[]"]', tr).value.trim();
            if (!k) return;
            var v = qs('.sapf-spec-value', tr).value.trim();
            var u = qs('.sapf-spec-unit', tr).value.trim();
            fd.append('spec_key[]', k);
            fd.append('spec_value[]', u ? (v + ' ' + u).trim() : v);
        });

        // Preguntas frecuentes.
        qsa('.sapf-faq', faqList).forEach(function (li, idx) {
            fd.append('faq_items[' + idx + '][question]', qs('.sapf-faq-q', li).value);
            fd.append('faq_items[' + idx + '][answer]', qs('.sapf-faq-a', li).value);
        });

        // Canónica: si es canónica, no mandar producto/URL.
        if (canonCheck && canonCheck.checked) { fd.delete('canonical_product_id'); fd.delete('canonical_url'); }

        // Imágenes nuevas (en el orden de la galería), ALT alineado y borradas.
        tiles().forEach(function (t) {
            var f = newFiles.get(t);
            if (!f) return;
            if (f.kind === 'existing') { fd.append('existing_image_ids[]', f.id); fd.append('image_source_order[]', 'existing'); }
            else if (f.kind === 'url') { fd.append('image_urls[]', f.url); fd.append('image_source_order[]', 'url'); }
            else { fd.append('images[]', f, f.name); fd.append('image_source_order[]', 'file'); }
            fd.append('image_alts[]', (qs('.sapf-new-alt', t) || {}).value || '');
        });
        deletedIds.forEach(function (id) { fd.append('delete_images[]', id); });

        // Campos vacíos opcionales que el backend espera ausentes o null.
        ['reorder_point', 'compare_price', 'shipping_cost', 'free_shipping_threshold', 'weight', 'height', 'width', 'length', 'og_image', 'canonical_url', 'canonical_product_id', 'material_type_id', 'primary_supplier_id']
            .forEach(function (k) { if (fd.has(k) && String(fd.get(k)).trim() === '') fd.delete(k); });
        ['price', 'cost', 'compare_price', 'shipping_cost', 'free_shipping_threshold'].forEach(function (k) {
            if (fd.has(k)) fd.set(k, String(fd.get(k)).replace(/[$,\s]/g, ''));
        });
        if (!fd.get('stock')) fd.set('stock', '0');
        return fd;
    }

    function send(fd) {
        return new Promise(function (resolve) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', C.saveUrl, true);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('X-CSRF-TOKEN', C.csrf);
            var hasUploads = newFiles.size > 0 || extraDirty.docs;
            var upBar = qs('#sapfUploadBar');
            var showUp = function (pct) {
                if (!upBar) return;
                upBar.hidden = false;
                var fill = qs('[data-upbar-fill]', upBar), txt = qs('[data-upbar-pct]', upBar);
                if (pct == null) { upBar.classList.add('is-indeterminate'); if (txt) txt.textContent = ''; return; }
                upBar.classList.remove('is-indeterminate');
                if (fill) fill.style.width = pct + '%';
                if (txt) txt.textContent = pct + ' %';
            };
            var hideUp = function () { if (upBar) { upBar.hidden = true; upBar.classList.remove('is-indeterminate'); } };
            if (hasUploads) {
                showUp(xhr.upload ? 0 : null);
                if (xhr.upload) xhr.upload.onprogress = function (e) {
                    if (!e.lengthComputable) { showUp(null); return; }
                    var p = Math.round(e.loaded / e.total * 100);
                    showUp(p);
                    status('Subiendo archivos… ' + p + ' %', 'info');
                };
            }
            xhr.onloadend = hideUp;
            xhr.onload = function () {
                var data = null;
                try { data = JSON.parse(xhr.responseText); } catch (x) { data = null; }
                resolve({ status: xhr.status, data: data, url: xhr.responseURL });
            };
            xhr.onerror = function () { resolve({ status: 0, data: null }); };
            xhr.send(fd);
        });
    }

    function save(opts) {
        opts = opts || {};
        if (saving || IS_VIEW) return Promise.resolve(false);
        if (!IS_CREATE && !isDirty()) { status('Sin cambios por guardar.', 'info'); return Promise.resolve(true); }

        // Limpia errores previos y valida todas las pestañas.
        qsa('.has-error', form).forEach(function (w) { w.classList.remove('has-error'); var b = qs(':scope > .sapf-error', w); if (b) b.hidden = true; });
        errors = [];
        Object.keys(C.tabs || {}).forEach(function (k) { tabBadge(k, null); });
        hideBanner();

        if (seoTitle && !seoTitle.value.trim()) seoTitle.value = seoSuggestion();
        var list = clientValidate(!!opts.draft);
        if (list.length) { presentErrors(list); return Promise.resolve(false); }

        saving = true;
        status(opts.draft ? 'Guardando borrador…' : 'Guardando…', 'info');
        return send(buildFormData(opts)).then(function (res) {
            saving = false;
            if (res.status === 422) {
                presentErrors(mapServerErrors(res.data && res.data.errors));
                return false;
            }
            if (res.status === 409) {
                var d = res.data || {};
                showBanner('conflict', '<strong>No se guardó:</strong> ' + escapeHtml(d.message || 'Otro usuario guardó este producto mientras lo editabas.') +
                    (d.updated_by ? ' (' + escapeHtml(d.updated_by) + ')' : ''), [
                    { label: 'Recargar la ficha', primary: true, onClick: function () { var S = sap(); if (S.dirty && S.dirty.set) S.dirty.set(false); window.location.reload(); } },
                ]);
                status('Otro usuario guardó antes: recarga para ver su versión.', 'bad');
                return false;
            }
            if (res.status === 423) { onLockLost((res.data && res.data.lock) || res.data); return false; }
            if (res.status === 403) { status('No tienes permiso para guardar productos.', 'bad'); return false; }
            if (res.status < 200 || res.status >= 400) {
                status('No se pudo guardar (error ' + res.status + '). Intenta de nuevo.', 'bad');
                return false;
            }
            return afterSave(res, opts);
        });
    }

    function afterSave(res, opts) {
        var d = res.data || {};
        var S = sap();
        if (S.dirty && S.dirty.set) S.dirty.set(false);
        lastDirty = false;
        var sku = d.sku || (qs('#sapfSku') || {}).value || C.sku;
        var reorderNeeded = !IS_CREATE && tiles().some(function (t) { return t.getAttribute('data-image-id'); })
            && tiles().filter(function (t) { return t.getAttribute('data-image-id'); }).map(function (t) { return t.getAttribute('data-image-id'); }).join(',')
               !== initialOrder.split(',').filter(function (k) { return deletedIds.indexOf(k) < 0; }).join(',');
        var chain = reorderNeeded ? saveOrderNow() : Promise.resolve(true);
        return chain.then(function () {
            var savedInactive = opts.draft || f4Value('availability') === 'draft' || !!(qs('input[name="is_active"]') && !qs('input[name="is_active"]').checked);
            var draftNote = savedInactive ? ' · sigue como borrador (inactivo)' : '';
            var msg;
            if (IS_CREATE) {
                msg = opts.draft ? 'Se creó como borrador · ' + sku + '. Actívalo en Organización para publicarlo.' : 'Producto creado · ' + sku + ' · ' + hhmm();
            } else {
                msg = 'Cambios guardados · ' + sku + ' · ' + hhmm() + draftNote;
            }
            try { sessionStorage.setItem('sapf-flash', JSON.stringify({ msg: msg, tone: 'ok' })); } catch (x) { /* privado */ }
            var target;
            // Alta desde la lupa de partidas de Cotizaciones (ventana con iframe, popup=1): avisa a la cotización.
            if (IS_CREATE && IN_POPUP) {
                try { sessionStorage.removeItem('sapf-flash'); } catch (x) { /* privado */ }
                window.parent.postMessage({ type: 'sap:product-created', id: d.id || null, sku: sku, active: !savedInactive }, window.location.origin);
                return true;
            }
            if (IS_CREATE && opts.saveNew) target = C.createUrl;
            else if (IS_CREATE) target = d.redirect || (d.id ? C.showUrlBase + '/' + d.id + '?modo=ver' : C.showUrlBase);
            else target = window.location.href;
            window.location.href = target;
            return true;
        });
    }

    var S0 = sap();
    if (S0.dirty && S0.dirty.onSave) S0.dirty.onSave(function () { return save({}); });
    if (!IS_CREATE && C.brokenDocs && C.brokenDocs.length && !qs('.sap-banner, [data-flash]')) {
        status('PDF roto: ' + C.brokenDocs.join(', ') + '. El archivo ya no está en el servidor; vuelve a subirlo en Especificaciones y documentación.', 'bad');
    }
    if (IS_CREATE && !qs('.sap-banner, [data-flash]')) status('Nuevo producto · los campos con * son obligatorios. El SKU es consecutivo; slug y título SEO se sugieren del nombre.', 'info');

    /* ───────────── acciones de la barra ───────────── */
    function copyProduct() {
        if (!C.productId) return;
        if (C.copyUrl) {
            fetch(C.copyUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': C.csrf },
                body: JSON.stringify({ id: C.productId }),
            }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (x) {
                    if (x.ok && (x.d.redirect || x.d.id)) { window.location.href = x.d.redirect || (C.showUrlBase + '/' + x.d.id + '?modo=editar'); }
                    else status((x.d && x.d.message) || 'No se pudo copiar el producto.', 'bad');
                }).catch(function () { status('No se pudo copiar el producto.', 'bad'); });
        } else {
            window.location.href = C.createUrl + '?from=' + C.productId;
        }
    }

    function discard() {
        if (!isDirty()) return;
        confirmBox({ title: '¿Descartar los cambios?', message: IS_CREATE ? 'Se vacía el formulario.' : 'Se recupera la versión guardada.', confirmLabel: 'Descartar', danger: true })
            .then(function (ok) {
                if (!ok) return;
                var S = sap(); if (S.dirty && S.dirty.set) S.dirty.set(false);
                window.location.reload();
            });
    }

    function runAction(id) {
        switch (id) {
            case 'save': save({}); break;
            case 'save-new': save({ saveNew: true }); break;
            case 'save-draft': save({ draft: true }); break;
            case 'discard': discard(); break;
            case 'undo': undo(); break;
            case 'redo': redo(); break;
            case 'copy': if (!IS_CREATE) copyProduct(); break;
            case 'refresh':
                if (isDirty()) {
                    confirmBox({ title: '¿Actualizar la ficha?', message: 'Pierdes los cambios sin guardar.', confirmLabel: 'Actualizar' })
                        .then(function (ok) { if (ok) { var S = sap(); if (S.dirty && S.dirty.set) S.dirty.set(false); window.location.reload(); } });
                } else window.location.reload();
                break;
            case 'print': window.print(); break;
            default: break; // history, delete, etc.: los manejan sus propios scripts.
        }
    }
    document.addEventListener('sap:action', function (e) { if (e.detail && e.detail.id) runAction(e.detail.id); });
    /* «Lo obligatorio» resalta la sección de la pestaña abierta. */
    document.addEventListener('sap:tab', function () { refreshProgress(); });
    qsa('[data-sap-run]').forEach(function (b) { b.addEventListener('click', function () { runAction(b.getAttribute('data-sap-run')); }); });

    // Plan B de atajos si la barra compartida no los registra (Ctrl+S, Ctrl+Z, Ctrl+Y).
    if (!sap().actions) {
        document.addEventListener('keydown', function (e) {
            if (!(e.ctrlKey || e.metaKey)) return;
            var k = e.key.toLowerCase();
            if (k === 's') { e.preventDefault(); runAction(e.shiftKey ? 'save-new' : 'save'); }
            else if (k === 'z' && !e.shiftKey && !/^(INPUT|TEXTAREA)$/.test(document.activeElement.tagName)) { e.preventDefault(); undo(); }
            else if (k === 'y' && !/^(INPUT|TEXTAREA)$/.test(document.activeElement.tagName)) { e.preventDefault(); redo(); }
        });
        window.addEventListener('beforeunload', function (e) { if (isDirty()) { e.preventDefault(); e.returnValue = ''; } });
    }

    /* Favorito (endpoint de LIST, si existe). */
    var fav = qs('#sapfFav');
    if (fav) fav.addEventListener('click', function () {
        fetch(fav.getAttribute('data-url'), {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': C.csrf },
            body: JSON.stringify({ entity_type: 'product', entity_id: C.productId, id: C.productId }),
        }).then(function (r) { return r.json(); }).then(function (d) {
            var on = !!(d.favorite !== undefined ? d.favorite : d.is_favorite);
            fav.textContent = on ? '★' : '☆';
            fav.setAttribute('aria-pressed', on ? 'true' : 'false');
            status(on ? 'Agregado a favoritos' : 'Quitado de favoritos', 'ok');
        }).catch(function () { status('No se pudo cambiar el favorito.', 'bad'); });
    });

    /* ═════════════ Fase 6: plantilla de specs, borrador como versión y bloqueo de edición ═════════════ */

    /* ── Plantilla de especificaciones de la categoría (solo avisa, nunca bloquea) ── */
    var specTpl = Array.isArray(C.specTemplates) ? C.specTemplates : [];
    var specTplBtn = qs('#sapfSpecTemplate');
    var specTplInfo = qs('#sapfSpecTplInfo');
    function specKeys() {
        return qsa('.sapf-spec', specBody).map(function (tr) {
            return { key: qs('input[name="spec_key[]"]', tr).value.trim().toLowerCase(), value: qs('.sapf-spec-value', tr).value.trim(), tr: tr };
        });
    }
    function requiredSpecMissing() {
        var have = specKeys();
        return (specTpl || []).filter(function (t) { return t.required; }).filter(function (t) {
            var row = have.filter(function (h) { return h.key === String(t.name).toLowerCase(); })[0];
            return !row || !row.value;
        }).map(function (t) { return t.name; });
    }
    function renderSpecTplInfo() {
        if (specTplBtn) specTplBtn.hidden = IS_VIEW || !specTpl.length;
        if (!specTplInfo) return;
        if (!specTpl.length) { specTplInfo.textContent = 'La categoría no tiene plantilla de especificaciones.'; return; }
        var req = specTpl.filter(function (t) { return t.required; }).map(function (t) { return t.name; });
        specTplInfo.textContent = 'La categoría tiene plantilla: ' + specTpl.length + (specTpl.length === 1 ? ' campo' : ' campos') +
            (req.length ? ', obligatorios: ' + req.join(', ') + ' (solo aviso)' : '') + '.';
    }
    function applySpecTemplate() {
        if (IS_VIEW || !specTpl.length) return;
        var have = specKeys().map(function (h) { return h.key; });
        var added = [];
        specTpl.forEach(function (t) {
            if (have.indexOf(String(t.name).toLowerCase()) >= 0) return;
            var tr = specRow(t.name, '', t.unit || '');
            specBody.appendChild(tr);
            added.push(tr);
        });
        if (!added.length) { status('Ya tienes todos los campos de la plantilla.', 'info'); return; }
        specsDirty = true;
        pushHistory({ custom: true, label: 'Aplicar plantilla', undo: function () { added.forEach(function (tr) { tr.remove(); }); syncSpecCount(); },
            redo: function () { added.forEach(function (tr) { specBody.appendChild(tr); }); syncSpecCount(); } });
        syncSpecCount(); refreshAll();
        status('Se agregaron ' + added.length + (added.length === 1 ? ' campo' : ' campos') + ' de la plantilla: llena sus valores.', 'ok');
        var first = qs('.sapf-spec-value', added[0]); if (first) first.focus();
    }
    if (specTplBtn) specTplBtn.addEventListener('click', applySpecTemplate);
    form.addEventListener('sap:f4-change', function (e) {
        var host = e.target.closest && e.target.closest('[data-sap-f4]');
        if (!host || host.getAttribute('data-name') !== 'category_id' || !C.specTemplateUrl) return;
        var id = f4Value('category_id');
        if (!id) { specTpl = []; renderSpecTplInfo(); refreshProgress(); return; }
        fetch(C.specTemplateUrl + '/' + encodeURIComponent(id), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { specTpl = (d && Array.isArray(d.effective)) ? d.effective : []; renderSpecTplInfo(); refreshProgress(); })
            .catch(function () { /* sin plantilla */ });
    });
    renderSpecTplInfo();

    /* ── Borrador como versión aparte (productos existentes) ── */
    var draftCard = qs('#sapfDraftCard');
    function jsonFetch(url, method, body) {
        return fetch(url, {
            method: method, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': C.csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { status: r.status, data: d || {} }; }); })
            .catch(function () { return { status: 0, data: {} }; });
    }
    function captureState() {
        var fields = [];
        var seen = {};
        qsa('[data-track][name]', form).forEach(function (i) {
            if (i.type === 'file' || i.closest('.sapf-spec') || i.closest('.sapf-faq')) return;
            var n = i.name; seen[n] = (seen[n] || 0);
            fields.push([n, readEl(i), seen[n]]);
            seen[n]++;
        });
        var f4 = {};
        Object.keys(f4Initial).forEach(function (n) { f4[n] = f4Rows(n); });
        var specs = qsa('.sapf-spec', specBody).map(function (tr) {
            return [qs('input[name="spec_key[]"]', tr).value, qs('.sapf-spec-value', tr).value, qs('.sapf-spec-unit', tr).value];
        });
        var faqs = faqList ? qsa('.sapf-faq', faqList).map(function (li) { return [qs('.sapf-faq-q', li).value, qs('.sapf-faq-a', li).value]; }) : [];
        return { fields: fields, f4: f4, specs: specs, faqs: faqs };
    }
    function restoreState(st) {
        if (!st) return;
        var byName = {};
        qsa('[data-track][name]', form).forEach(function (i) {
            if (i.type === 'file' || i.closest('.sapf-spec') || i.closest('.sapf-faq')) return;
            (byName[i.name] = byName[i.name] || []).push(i);
        });
        (st.fields || []).forEach(function (f) {
            var list = byName[f[0]]; var i = list && list[f[2] || 0];
            if (i) writeEl(i, f[1]);
        });
        Object.keys(st.f4 || {}).forEach(function (n) { if (n in f4Initial) f4Set(n, st.f4[n] || []); });
        if (Array.isArray(st.specs) && specBody) {
            qsa('.sapf-spec', specBody).forEach(function (tr) { tr.remove(); });
            st.specs.forEach(function (s) {
                var tr = specRow(s[0], '', '');
                qs('.sapf-spec-value', tr).value = s[1] || '';
                qs('.sapf-spec-unit', tr).value = s[2] || '';
                specBody.appendChild(tr);
            });
            specsDirty = true; syncSpecCount();
        }
        if (Array.isArray(st.faqs) && faqList) {
            qsa('.sapf-faq', faqList).forEach(function (li) { li.remove(); });
            st.faqs.forEach(function (q) {
                var li = el('li', 'sapf-faq');
                li.innerHTML = '<input type="text" class="sapf-faq-q" placeholder="Pregunta" data-track>' +
                    '<textarea class="sapf-faq-a" rows="2" placeholder="Respuesta" data-track></textarea>' +
                    '<button type="button" class="sapf-link is-danger" data-faq-remove>Quitar</button>';
                qs('.sapf-faq-q', li).value = q[0] || ''; qs('.sapf-faq-a', li).value = q[1] || '';
                faqList.appendChild(li);
                qsa('[data-track]', li).forEach(function (i) { tracked.push(i); initial.set(i, ''); lastValue.set(i, readEl(i)); });
            });
            faqsDirty = true; syncFaqEmpty();
        }
        tracked.forEach(function (i) { lastValue.set(i, readEl(i)); });
        refreshAll();
    }
    function draftEntries() {
        var fd = buildFormData({});
        var out = [];
        fd.forEach(function (v, k) { if (typeof v === 'string' && k !== '_token' && k !== '_method' && k !== 'expected_updated_at') out.push([k, v]); });
        return out;
    }
    function renderDraftCard(d) {
        if (!draftCard) return;
        C.draft = d;
        draftCard.setAttribute('data-has-draft', d ? '1' : '0');
        var t = qs('#sapfDraftTitle'), sub = qs('#sapfDraftSub'), acts = qs('#sapfDraftActions'), table = qs('#sapfDraftTable'), stale = qs('#sapfDraftStale');
        var n = d ? (d.rows || []).length : 0;
        if (t) t.textContent = d ? 'Cambios en borrador · ' + n + (n === 1 ? ' campo' : ' campos') : 'Sin cambios en borrador';
        if (sub) sub.textContent = d ? 'Guardado por ' + (d.by || 'ti') + ' el ' + d.at + '. Lo publicado no cambia hasta que lo publiques.'
            : '«Guardar borrador» guarda tus cambios aparte, sin tocar lo publicado, para publicarlos todos juntos después.';
        if (acts) acts.hidden = !d;
        if (stale) stale.hidden = !(d && d.stale);
        if (table) {
            var body = qs('tbody', table); body.innerHTML = '';
            (d ? d.rows : []).forEach(function (r) {
                var tr = el('tr');
                tr.appendChild(el('td', '', r.label));
                var a = el('td', 'sapf-muted', r.published); a.title = r.published; tr.appendChild(a);
                var b = el('td', '', r.draft); b.title = r.draft; tr.appendChild(b);
                var td = el('td'); var go = el('button', 'sapf-link', tabLabel(r.tab) + ' →'); go.type = 'button'; go.setAttribute('data-go-tab', r.tab); td.appendChild(go); tr.appendChild(td);
                tr.appendChild(el('td', '', (d.by || '') + ' · ' + d.at_time));
                body.appendChild(tr);
            });
            table.hidden = !n;
        }
        tabBadge('borrador', d && n ? { type: 'pending', value: 'Borrador · ' + n } : null);
    }
    if (draftCard) draftCard.addEventListener('click', function (e) {
        var go = e.target.closest('[data-go-tab]');
        if (go) showTab(go.getAttribute('data-go-tab'));
    });
    function saveVersion() {
        if (IS_CREATE || IS_VIEW || !C.draftUrls) return;
        if (!isDirty()) { status('Sin cambios para guardar en el borrador.', 'info'); return; }
        status('Guardando borrador…', 'info');
        jsonFetch(C.draftUrls.store, 'POST', { entries: draftEntries(), state: captureState(), base_updated_at: (C.draft && C.draft.base) || C.updatedAt }).then(function (res) {
            if (res.status !== 200) { status((res.data && res.data.message) || 'No se pudo guardar el borrador.', 'bad'); return; }
            // Lo capturado queda en el borrador: la pantalla ya no tiene cambios «sin guardar».
            tracked.forEach(function (i) { initial.set(i, readEl(i)); lastValue.set(i, readEl(i)); });
            Object.keys(f4Initial).forEach(function (n) { f4Initial[n] = f4State(n); f4Last[n] = f4Rows(n); });
            var lostFiles = extraDirty.images || extraDirty.docs;
            specsDirty = false; faqsDirty = false; lastDirty = null;
            renderDraftCard(res.data.draft);
            refreshAll();
            status(res.data.message + (lostFiles ? ' · las imágenes y documentos nuevos no van en el borrador' : ''), 'ok');
        });
    }
    function publishDraft() {
        if (!C.draftUrls || !C.draft) return;
        var n = (C.draft.rows || []).length;
        confirmBox({ title: '¿Publicar el borrador?', message: 'Se aplican a lo publicado los cambios del borrador' + (n ? ' (' + n + (n === 1 ? ' campo' : ' campos') + ')' : '') + '.' +
            (isDirty() ? ' Los cambios en pantalla que no guardaste en el borrador se pierden.' : ''), confirmLabel: 'Publicar' }).then(function (ok) {
            if (!ok) return;
            status('Publicando borrador…', 'info');
            jsonFetch(C.draftUrls.publish, 'POST', {}).then(function (res) {
                var d = res.data || {};
                if (res.status === 200) {
                    var S = sap(); if (S.dirty && S.dirty.set) S.dirty.set(false);
                    lastDirty = false; releaseLock(true);
                    try { sessionStorage.setItem('sapf-flash', JSON.stringify({ msg: d.message || 'Borrador publicado', tone: 'ok' })); } catch (x) { /* privado */ }
                    window.location.href = d.redirect || window.location.href;
                    return;
                }
                if (res.status === 422 && d.errors) {
                    var first = Object.keys(d.errors).slice(0, 3).map(function (k) { return escapeHtml(d.errors[k][0]); }).join(' · ');
                    showBanner('errors', '<strong>No se publicó:</strong> ' + escapeHtml(d.message || '') + (first ? ' ' + first : ''), []);
                } else if (res.status === 409 || res.status === 423) {
                    showBanner('conflict', '<strong>No se publicó:</strong> ' + escapeHtml(d.message || 'Lo publicado cambió.'), [
                        { label: 'Recargar la ficha', primary: true, onClick: function () { var S = sap(); if (S.dirty && S.dirty.set) S.dirty.set(false); window.location.reload(); } },
                    ]);
                }
                status(d.message || ('No se pudo publicar el borrador (error ' + res.status + ').'), 'bad');
            });
        });
    }
    function discardDraft() {
        if (!C.draftUrls || !C.draft) return;
        confirmBox({ title: '¿Descartar el borrador?', message: 'Se borra el borrador guardado y queda lo publicado.', confirmLabel: 'Descartar borrador', danger: true }).then(function (ok) {
            if (!ok) return;
            jsonFetch(C.draftUrls.destroy, 'DELETE').then(function (res) {
                if (res.status !== 200) { status('No se pudo descartar el borrador.', 'bad'); return; }
                renderDraftCard(null); hideBanner();
                status(res.data.message || 'Borrador descartado', 'ok');
            });
        });
    }
    qsa('[data-draft-publish]').forEach(function (b) { b.addEventListener('click', publishDraft); });
    qsa('[data-draft-discard]').forEach(function (b) { b.addEventListener('click', discardDraft); });
    document.addEventListener('sap:action', function (e) { if (e.detail && e.detail.id === 'save-version') saveVersion(); });
    if (C.draft) renderDraftCard(C.draft);
    // Al entrar a Editar con un borrador abierto: «Continuar» lo carga en la ficha, «Descartar» lo borra.
    if (MODE === 'editar' && C.draft && C.draft.state) {
        setTimeout(function () {
            showBanner('info', '<strong>Tienes un borrador de ' + escapeHtml(C.draft.at) + '.</strong> ¿Lo cargas para seguir editando?' +
                (C.draft.stale ? ' Lo publicado cambió después: revisa antes de publicar.' : ''), [
                { label: 'Continuar', primary: true, onClick: function () { hideBanner(); restoreState(C.draft.state); status('Borrador cargado: revisa y publica, o guarda de nuevo el borrador.', 'info'); } },
                { label: 'Descartar', onClick: function () { hideBanner(); jsonFetch(C.draftUrls.destroy, 'DELETE').then(function () { renderDraftCard(null); status('Borrador descartado: queda lo publicado', 'ok'); }); } },
            ]);
        }, 0);
    }

    /* ── Bloqueo de edición ── */
    var lockLost = false;
    var hadActivity = true;
    function currentTab() {
        var p = qsa('[data-sap-tab-panel]').filter(function (x) { return !x.hidden; })[0];
        return p ? p.getAttribute('data-sap-tab-panel') : '';
    }
    function releaseLock(sync) {
        if (!C.lockUrls || MODE !== 'editar' || lockLost) return;
        var fd = new FormData(); fd.append('_token', C.csrf);
        if (navigator.sendBeacon && !sync) { navigator.sendBeacon(C.lockUrls.release, fd); return; }
        try { fetch(C.lockUrls.release, { method: 'POST', credentials: 'same-origin', body: fd, keepalive: true }); } catch (x) { /* nada */ }
    }
    function onLockLost(d) {
        lockLost = true;
        setAction('save', false);
        var idle = d && d.idle;
        var msg = idle
            ? '<strong>El bloqueo se liberó por inactividad.</strong> Vuelve a tomarlo para seguir editando; tus cambios siguen en pantalla.'
            : '<strong>' + escapeHtml((d && d.by) || 'Otro usuario') + ' tomó el control a las ' + escapeHtml((d && d.since) || hhmm()) + '.</strong> Ya no puedes guardar sobre lo publicado; tus cambios siguen en pantalla: guárdalos como borrador para no perderlos.';
        var buttons = [];
        if (C.draftUrls) buttons.push({ label: 'Guardar borrador', primary: true, onClick: saveVersion });
        if (idle) buttons.push({ label: 'Seguir editando', primary: !C.draftUrls, onClick: function () {
            jsonFetch(C.lockUrls.heartbeat, 'POST', { tab: currentTab(), active: true }).then(function (r) {
                if (r.status === 200) { lockLost = false; hideBanner(); refreshDirty(); lastDirty = null; refreshAll(); status('Edición retomada: el producto quedó bloqueado a tu nombre', 'info'); }
                else onLockLost(r.data);
            });
        } });
        showBanner('conflict', msg, buttons);
        status(idle ? 'Bloqueo liberado por inactividad' : 'Otro usuario tomó el control de este producto', 'bad');
    }
    if (MODE === 'editar' && C.lockUrls) {
        ['input', 'keydown', 'click', 'scroll'].forEach(function (ev) { document.addEventListener(ev, function () { hadActivity = true; }, { passive: true, capture: true }); });
        setInterval(function () {
            if (lockLost) return;
            var active = hadActivity; hadActivity = false;
            jsonFetch(C.lockUrls.heartbeat, 'POST', { tab: currentTab(), active: active }).then(function (r) {
                if (r.status === 423) onLockLost(r.data);
            });
        }, 30000);
        window.addEventListener('pagehide', function () { releaseLock(false); });
    }

    // Solo ver porque otro usuario edita: aviso con «Avisarme cuando termine», «Editar ahora» y «Tomar el control».
    var lockBanner = qs('#sapfLockBanner');
    var lockDialog = qs('#sapfLockDialog');
    var lockPoll = null;
    function setLockFree(st) {
        if (!lockBanner) return;
        lockBanner.classList.add('is-free');
        lockBanner.hidden = false;
        var who = (C.lock && C.lock.by) || 'El otro usuario';
        var last = st && st.last;
        qs('[data-lock-title]', lockBanner).textContent = who + ' guardó y liberó el producto' + (last && last.at ? ' a las ' + last.at : '') + '.';
        qs('[data-lock-sub]', lockBanner).textContent = 'Ya puedes editarlo; verás sus cambios en el historial.';
        qsa('[data-lock-notify],[data-lock-waiting],[data-lock-takeover]', lockBanner).forEach(function (x) { x.hidden = true; });
        var now = qs('[data-lock-edit-now]', lockBanner); if (now) now.hidden = false;
        var icon = qs('[data-lock-icon]', lockBanner); if (icon) icon.setAttribute('d', 'M5 11h14a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2ZM7 11V7a5 5 0 0 1 9.9-1');
        if (lockPoll) { clearInterval(lockPoll); lockPoll = null; }
    }
    function pollLock(fast) {
        if (!C.lockUrls) return;
        if (lockPoll) clearInterval(lockPoll);
        var tick = function () {
            jsonFetch(C.lockUrls.status, 'GET').then(function (r) {
                if (r.status !== 200) return;
                if (!r.data.locked) {
                    setLockFree(r.data);
                    if (fast) { toast(((C.lock && C.lock.by) || 'El otro usuario') + ' liberó «' + (C.productName || 'el producto') + '»: ya puedes editar', { tone: 'ok' }); status('Producto liberado · ya puedes editar', 'ok'); }
                }
            });
        };
        lockPoll = setInterval(tick, fast ? 15000 : 60000);
    }
    function closeLockDialog() { if (lockDialog) lockDialog.remove(); lockDialog = null; }
    function notifyMe() {
        closeLockDialog();
        if (lockBanner) {
            qsa('[data-lock-notify]', lockBanner).forEach(function (x) { x.hidden = true; });
            var w = qs('[data-lock-waiting]', lockBanner); if (w) w.hidden = false;
        }
        status('Te avisaremos cuando ' + ((C.lock && C.lock.by) || 'el otro usuario') + ' termine de editar «' + (C.productName || '') + '»', 'info');
        pollLock(true);
    }
    function takeOver() {
        if (!C.lockUrls) return;
        confirmBox({ title: '¿Tomar el control?', message: ((C.lock && C.lock.by) || 'El otro usuario') + ' ya no podrá guardar sobre lo publicado; sus cambios en pantalla no se pierden si los guarda como borrador. Queda en la bitácora.', confirmLabel: 'Tomar el control', danger: true })
            .then(function (ok) {
                if (!ok) return;
                jsonFetch(C.lockUrls.takeover, 'POST', { tab: currentTab() || 'informacion' }).then(function (r) {
                    if (r.status === 200 && r.data.redirect) window.location.href = r.data.redirect;
                    else status((r.data && r.data.message) || 'No se pudo tomar el control.', 'bad');
                });
            });
    }
    qsa('[data-lock-notify]').forEach(function (b) { b.addEventListener('click', notifyMe); });
    qsa('[data-lock-takeover]').forEach(function (b) { b.addEventListener('click', takeOver); });
    qsa('[data-lock-view]').forEach(function (b) { b.addEventListener('click', function () {
        closeLockDialog();
        status('Solo ver: ' + ((C.lock && C.lock.by) || 'otro usuario') + ' está editando este producto desde las ' + ((C.lock && C.lock.since) || ''), 'info');
    }); });
    if (lockDialog) document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && lockDialog) { closeLockDialog(); } });
    if (C.lock && IS_VIEW) {
        setAction('edit', false);
        pollLock(false);
    }

    /* ───────────── arranque ───────────── */
    if (C.productId) {
        var S1 = sap();
        if (S1.selection && S1.selection.set) S1.selection.set([C.productId]);
    }
    try {
        var flash = sessionStorage.getItem('sapf-flash');
        if (flash) {
            sessionStorage.removeItem('sapf-flash');
            var f = JSON.parse(flash);
            status(f.msg, f.tone || 'ok', IS_CREATE ? {} : { actions: [] });
            if (!IS_CREATE) showBanner('ok', escapeHtml(f.msg), []);
            setTimeout(hideBanner, 6000);
        }
    } catch (x) { /* sin sessionStorage */ }

    if (IS_CREATE && C.hasMaterialTypes && !f4Value('material_type_id') && f4Value('category_id')) applySuggestedType(false);
    if (IS_CREATE && slugInput && !slugInput.value && nameInput && nameInput.value) slugInput.value = slugify(nameInput.value);
    // El estado inicial incluye lo que el propio arranque rellenó (sugerencias), para no marcar «sin guardar» de entrada.
    tracked.forEach(function (i) { initial.set(i, readEl(i)); lastValue.set(i, readEl(i)); });
    Object.keys(f4Initial).forEach(function (n) { f4Initial[n] = f4State(n); f4Last[n] = f4Rows(n); });
    syncGallery();
    initialOrder = orderKey();
    extraDirty.images = false;
    syncSpecCount();
    syncFaqEmpty();
    syncUndoButtons();
    lastDirty = null;
    refreshAll();
    if (IS_CREATE) {
        // En Crear, Guardar siempre está activo y Descartar solo cuando hay algo escrito.
        setAction('save', true);
    }
})();
