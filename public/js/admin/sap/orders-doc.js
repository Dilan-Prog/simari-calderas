/*
 * Pedidos v2 · documento (Crear / Editar). Porta la cabecera, las pestañas, la barra de acciones, el guardado,
 * el diálogo de inicio «Con referencia a cotización» / «Sin referencia», «Registrar entrega» y «Cambiar estado»
 * de Pedido-crear.dc.html (Editar = MODE 'editar'). Las posiciones son de orders-items.js (window.OrdersItems).
 *
 * Datos: window.QV2_ORDER_DOC = {mode, order:{…, items}, urls:{store, update, f4, fromQuote, show, index, delivery, status},
 *   can:{…}, catalogs:{statuses, warehouses}}. Guardado: POST urls.store / PUT urls.update en JSON (draft 0|1,
 *   expected_updated_at) → {ok, id, order_number, redirect, message} · 422 {message, errors} · 409 conflicto.
 * Entrega: POST urls.delivery (marcador de la partida: __ITEM__, __ID__ o {item}). Estado: POST urls.status {status, reason}.
 * Técnicos (pestaña Servicio técnico): chips con × y lista de la ayuda F4 «technicians» (patrón de quotes-techs.js);
 *   van en el payload como technician_ids[] (vacío = quitar todos). «Generar servicio»: POST urls.service.
 * ES5, sin build. Depende de sap-shell, sap-f4 y sap-datepicker.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    var DOC = window.QV2_ORDER_DOC;
    if (!DOC || SAP.ordersDoc) return;

    var U = DOC.urls || {};
    var O = DOC.order || {};
    var CAN = DOC.can || {};
    var CAT = DOC.catalogs || {};
    var MODE = DOC.mode;
    var isCreate = MODE === 'crear', isEdit = MODE === 'editar';
    var TAB_NAMES = { line: 'Cabecera', items: 'Partidas', comercial: 'Datos comerciales', entrega: 'Entrega', servicio: 'Servicio técnico', notas: 'Notas', status: 'Status', registro: 'Registro' };
    var FIELD_LBL = {
        customer_id: 'Cliente', contact_id: 'Contacto', quote_id: 'Cotización origen', customer_purchase_order_id: 'OC del cliente',
        warehouse_id: 'Almacén', delivery_date: 'Fecha de entrega', notes: 'Notas', internal_note: 'Nota interna',
        technician_ids: 'Técnicos'
    };
    var STATUS_FALLBACK = [
        { key: 'pendiente', label: 'Pendiente', tone: 'neu' }, { key: 'en_preparacion', label: 'En preparación', tone: 'info' },
        { key: 'parcialmente_entregado', label: 'Parcialmente entregado', tone: 'warn' }, { key: 'entregado', label: 'Entregado', tone: 'ok' },
        { key: 'cancelado', label: 'Cancelado', tone: 'bad' }
    ];
    var STATUS_SUB = {
        pendiente: 'Capturado; almacén aún no lo prepara', en_preparacion: 'Almacén está surtiendo el material',
        parcialmente_entregado: 'Lo calcula el sistema con las entregas', entregado: 'Lo calcula el sistema al entregar todo',
        cancelado: 'Pide motivo · el pedido ya no se surte'
    };

    var root, form, items, baseline = null, baseObj = null, baseItems = null, expected = O.updated_at || null;
    var serviceItems = 0, readonly = false, busy = false, lastErrors = [], errIdx = 0, quoteRef = null, techs = [], currentTab = 'comercial';

    // ---------- utilidades ----------
    function $(s, c) { return (c || document).querySelector(s); }
    function $$(s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function dtxt(iso) { return SAP.datepicker ? SAP.datepicker.format(iso) : (iso || ''); }
    function today() { return DOC.today || (SAP.datepicker ? SAP.datepicker.today() : new Date().toISOString().slice(0, 10)); }
    function hhmm() { return SAP.util && SAP.util.hhmm ? SAP.util.hhmm() : ''; }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone, opts); }
    function joinY(list) { return list.length < 2 ? list.join('') : list.slice(0, -1).join(', ') + ' y ' + list[list.length - 1]; }
    function folio() { return O.order_number || O.folio || 'el pedido'; }
    function money(n, cur) { return '$' + (Number(n) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + (cur === 'USD' ? ' USD' : ''); }
    function f4Url(entity) {
        var t = U.f4 || '';
        if (!t) return '';
        return t.indexOf('__ENTITY__') >= 0 ? t.replace('__ENTITY__', entity) : t.replace(/\/$/, '') + '/' + entity;
    }
    /** Sustituye el marcador de la URL (__ITEM__, __QUOTE__, __ID__, {item}, {quote}); sin marcador agrega /id. */
    function fillUrl(tpl, id, keys) {
        if (!tpl) return '';
        var all = (keys || []).concat(['__ID__']);
        for (var i = 0; i < all.length; i++) if (tpl.indexOf(all[i]) >= 0) return tpl.replace(all[i], encodeURIComponent(id));
        return tpl.replace(/\/$/, '') + '/' + encodeURIComponent(id);
    }
    function quoteUrl(id) { return id && U.quoteShowTpl ? U.quoteShowTpl.replace('__ID__', encodeURIComponent(id)) : null; }
    function statuses() { return (CAT.statuses && CAT.statuses.length) ? CAT.statuses : STATUS_FALLBACK; }
    function statusOf(key) { var s = statuses().filter(function (x) { return x.key === key; })[0]; return s || { key: key, label: key || '—', tone: 'neu' }; }

    // ---------- campos ----------
    function f4(name) { return form.querySelector('[data-sap-f4][data-name="' + name + '"]'); }
    function f4Row(name) { var w = f4(name); var r = w && SAP.f4 ? SAP.f4.field.get(w) : []; return r[0] || null; }
    function f4Set(name, row, silent) { var w = f4(name); if (w && SAP.f4) SAP.f4.field.set(w, row ? [row] : [], silent); }
    function f4Params(name, params) { var w = f4(name); if (w) w.setAttribute('data-params', JSON.stringify(params || {})); }
    function dp(name) { return form.querySelector('[data-sap-dp][data-name="' + name + '"]'); }
    function input(name) { return form.querySelector('textarea[name="' + name + '"], input[name="' + name + '"]:not([type="hidden"])') || form.querySelector('input[type="hidden"][name="' + name + '"]'); }
    function get(name) {
        if (f4(name)) { var r = f4Row(name); return r ? String(r.id) : ''; }
        var d = dp(name);
        if (d) return SAP.datepicker.get(d);
        var i = input(name);
        return i ? String(i.value).trim() : '';
    }
    function setInput(name, v) { var i = input(name); if (i) i.value = v == null ? '' : v; }
    function rowOf(obj, labelKeys) {
        if (!obj || obj.id == null) return null;
        var lbl = '';
        for (var i = 0; i < labelKeys.length; i++) if (obj[labelKeys[i]]) { lbl = obj[labelKeys[i]]; break; }
        return { id: String(obj.id), label: String(lbl || ('#' + obj.id)) };
    }
    function whRow(w, id) {
        if (!w && id) w = (CAT.warehouses || []).filter(function (x) { return String(x.id) === String(id); })[0] || { id: id };
        if (!w || w.id == null) return null;
        var code = w.code || '';
        return { id: String(w.id), label: w.label || (code ? code + ' · ' + (w.name || '') : (w.name || ('Almacén #' + w.id))), code: code };
    }

    // ---------- partidas (OrdersItems o respaldo de solo lectura) ----------
    function stubItems() {
        var list = (O.items || []).slice();
        return {
            stub: true,
            getItems: function () { return list.map(function (l) { return { id: l.id, quote_item_id: l.quote_item_id, product_id: l.product_id, name: l.name, unit: l.unit, qty_ordered: l.qty_ordered, warehouse_id: l.warehouse_id, delivery_date: l.delivery_date, unit_price: l.unit_price, discount_percent: l.discount_percent }; }); },
            getLines: function () { return list.map(function (l, i) { return { id: l.id, pos: (i + 1) * 10, qty: l.qty_ordered, delivered: l.qty_delivered, pending: l.qty_pending, locked: l.locked }; }); },
            selectedLine: function () { return null; }, replaceAll: function (x) { list = (x || []).slice(); }, applyServerItem: function () { return false; },
            setHeader: function () {}, validate: function () { return []; }, markServerErrors: function () {}, clearErrors: function () {},
            onChange: function () {}, onSelect: function () {}, count: function () { return list.length; }, focus: function () {}, setEditable: function () {}, render: function () {}
        };
    }
    function headerWarehouse() {
        var r = f4Row('warehouse_id');
        if (!r) return null;
        var w = (CAT.warehouses || []).filter(function (x) { return String(x.id) === String(r.id); })[0];
        return { id: parseInt(r.id, 10) || null, code: r.code || (w && w.code) || String(r.label || '').split(' · ')[0] };
    }
    function pushHeader() {
        var wh = headerWarehouse();
        items.setHeader({ warehouse_id: wh ? wh.id : null, warehouse_code: wh ? wh.code : '', generalDate: get('delivery_date') });
    }

    // ---------- payload ----------
    function payload(draft) {
        var o = {
            customer_id: parseInt(get('customer_id'), 10) || null,
            contact_id: parseInt(get('contact_id'), 10) || null,
            quote_id: quoteRef ? (parseInt(quoteRef.id, 10) || null) : null,
            customer_purchase_order_id: parseInt(get('customer_purchase_order_id'), 10) || null,
            warehouse_id: parseInt(get('warehouse_id'), 10) || null,
            delivery_date: get('delivery_date') || null,
            internal_note: get('internal_note'),
            notes: get('notes'),
            draft: draft ? 1 : 0,
            items: items.getItems()
        };
        o.technician_ids = techs.map(function (t) { return Number(t.id); }).filter(Boolean);
        if (!isCreate && expected) o.expected_updated_at = expected;
        return o;
    }
    function snapshot() { var o = payload(false); delete o.expected_updated_at; delete o.draft; return o; }
    function isDirty() { return baseline !== null && JSON.stringify(snapshot()) !== baseline; }
    /** Cambios contra lo guardado: campos de cabecera + partidas agregadas, borradas o modificadas. */
    function changedList() {
        if (!baseObj) return [];
        var cur = snapshot(), out = [];
        Object.keys(FIELD_LBL).forEach(function (k) {
            if (JSON.stringify(cur[k] == null ? '' : cur[k]) !== JSON.stringify(baseObj[k] == null ? '' : baseObj[k])) out.push(FIELD_LBL[k]);
        });
        var before = {}, seen = {};
        (baseItems || []).forEach(function (it, i) { before[it.id ? 'id' + it.id : 'n' + i] = JSON.stringify(it); });
        cur.items.forEach(function (it, i) {
            var k = it.id ? 'id' + it.id : 'n' + i;
            seen[k] = 1;
            if (!before[k]) out.push('Pos. ' + ((i + 1) * 10) + ' nueva');
            else if (before[k] !== JSON.stringify(it)) out.push('Pos. ' + ((i + 1) * 10));
        });
        Object.keys(before).forEach(function (k) { if (!seen[k]) out.push('Partida borrada'); });
        return out;
    }
    function resetBaseline() { baseObj = snapshot(); baseline = JSON.stringify(baseObj); baseItems = JSON.parse(JSON.stringify(baseObj.items)); }

    // ---------- validación ----------
    function validate(draft) {
        var E = [];
        function add(field, tab, msg) { E.push({ field: field, tab: tab, msg: msg }); }
        if (!get('customer_id')) add('customer_id', 'line', 'Elige el cliente del pedido.');
        if (!items.count()) add('items', 'items', 'Agrega al menos una partida: escribe un material en la primera fila vacía.');
        else items.validate().forEach(function (m) { if (!draft || /debajo de lo entregado|entero/.test(m)) add('items', 'items', m); });
        if (!draft && !get('delivery_date') && items.getItems().some(function (i) { return !i.delivery_date; })) add('delivery_date', 'line', 'Indica la fecha de entrega general (o una fecha en cada posición).');
        return E;
    }
    function fieldWraps(field) { var w = form.querySelector('#fld-' + field); return w ? [w] : []; }
    function clearMarks() {
        $$('.is-invalid', form).forEach(function (w) { w.classList.remove('is-invalid'); });
        $$('.qd-msg', form).forEach(function (m) { m.remove(); });
        var le = $('#odLineErr'); if (le) { le.hidden = true; le.textContent = ''; }
        $$('[data-qd-tab] [data-err]', form).forEach(function (b) { b.hidden = true; });
    }
    function markErrors(E) {
        clearMarks();
        var byTab = {}, lineMsgs = [];
        E.forEach(function (e) {
            byTab[e.tab] = (byTab[e.tab] || 0) + 1;
            if (e.tab === 'line') lineMsgs.push(e.msg);
            fieldWraps(e.field).forEach(function (w) {
                w.classList.add('is-invalid');
                if (e.tab !== 'line' && !w.querySelector('.qd-msg')) { var m = document.createElement('span'); m.className = 'qd-msg'; m.textContent = e.msg; m.title = e.msg; w.appendChild(m); }
            });
        });
        var le = $('#odLineErr');
        if (le && lineMsgs.length) { le.textContent = lineMsgs.join(' · '); le.hidden = false; }
        Object.keys(byTab).forEach(function (t) { var b = form.querySelector('[data-qd-tab="' + t + '"] [data-err]'); if (b) { b.textContent = byTab[t]; b.hidden = false; } });
    }
    function banner(tone, html, actions) {
        var b = $('#odBanner');
        if (!b) return;
        if (!html) { b.hidden = true; b.innerHTML = ''; return; }
        b.setAttribute('data-tone', tone);
        b.innerHTML = '<span class="qd-banner__txt">' + html + '</span>';
        (actions || []).forEach(function (a) {
            var x = document.createElement('button');
            x.type = 'button'; x.className = 'qd-banner__act'; x.textContent = a.label;
            x.addEventListener('click', a.onClick);
            b.appendChild(x);
        });
        var close = document.createElement('button');
        close.type = 'button'; close.className = 'qd-banner__x'; close.setAttribute('aria-label', 'Cerrar aviso'); close.innerHTML = '&times;';
        close.addEventListener('click', function () { banner(); });
        b.appendChild(close);
        b.hidden = false;
    }
    function showErrors(E, verb) {
        lastErrors = E; errIdx = 0;
        markErrors(E);
        if (!E.length) { banner(); return; }
        var zones = [];
        E.forEach(function (e) { var z = TAB_NAMES[e.tab] || e.tab; if (zones.indexOf(z) < 0) zones.push(z); });
        var head = verb || 'No se guardó';
        var txt = E.length === 1 ? '<b>' + esc(head) + ':</b> 1 error en ' + esc(zones[0]) + ' — ' + esc(E[0].msg)
            : '<b>' + esc(head) + ':</b> ' + E.length + ' errores en ' + esc(joinY(zones)) + '.';
        var acts = [{ label: 'Ir al error →', onClick: function () { goError(0); } }];
        if (E.length > 1) acts.push({ label: 'Siguiente · 1 de ' + E.length, onClick: function (ev) { errIdx = (errIdx + 1) % lastErrors.length; goError(errIdx); ev.target.textContent = 'Siguiente · ' + (errIdx + 1) + ' de ' + lastErrors.length; } });
        banner('bad', txt, acts);
        status(head + ': ' + E.length + (E.length === 1 ? ' error' : ' errores') + ' · ' + E[0].msg, 'bad', { actions: [{ label: 'Ir al error →', onClick: function () { goError(0); } }] });
    }
    function goError(i) {
        var e = lastErrors[i];
        if (!e) return;
        errIdx = i;
        status('Error ' + (i + 1) + ' de ' + lastErrors.length + ' · ' + (TAB_NAMES[e.tab] || '') + ': ' + e.msg, 'bad');
        if (e.tab === 'items') { items.focus(); return; }
        if (e.tab !== 'line') { unfoldHead(); showTab(e.tab); }
        var w = fieldWraps(e.field)[0];
        if (!w) return;
        var f = w.querySelector('input:not([type="hidden"]):not([disabled]), textarea, [data-f4-display], [data-dp-display]');
        if (f) try { f.focus(); } catch (x) {}
        w.classList.add('is-flash');
        setTimeout(function () { w.classList.remove('is-flash'); }, 1600);
    }

    // ---------- pestañas y cabecera ----------
    function showTab(key) {
        if (!form.querySelector('[data-qd-panel="' + key + '"]')) return;
        currentTab = key;
        if (key === 'servicio') loadTechList();
        $$('[data-qd-tab]', form).forEach(function (t) {
            var on = t.getAttribute('data-qd-tab') === key;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
        });
        $$('[data-qd-panel]', form).forEach(function (p) { p.hidden = p.getAttribute('data-qd-panel') !== key; });
        try { var u = new URL(window.location.href); u.searchParams.set('cab', key); history.replaceState(history.state, '', u.toString()); } catch (e) {}
    }
    function unfoldHead() { var b = $('#odHeadToggle'); if (b && b.getAttribute('aria-expanded') === 'false') toggleHead(); }
    function toggleHead() {
        var b = $('#odHeadToggle');
        var open = b.getAttribute('aria-expanded') !== 'true';
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
        var lbl = open ? 'Plegar cabecera' : 'Desplegar cabecera';
        b.setAttribute('aria-label', lbl); b.title = lbl;
        $('#odHead').classList.toggle('is-folded', !open);
        var fd = $('#odFolded'); if (fd) fd.hidden = open;
    }

    // ---------- referencia (cotización origen) ----------
    function paintQuoteRef() {
        var box = $('#odQuoteRef');
        var hid = input('quote_id');
        if (hid) hid.value = quoteRef ? quoteRef.id : '';
        if (box) {
            if (quoteRef) {
                var num = quoteRef.number || quoteRef.label || ('#' + quoteRef.id);
                box.innerHTML = (quoteRef.url ? '<a class="qd-link qd-mono" href="' + esc(quoteRef.url) + '" target="_blank" rel="noopener" title="Abrir la cotización ' + esc(num) + ' en otra pestaña">' + esc(num) + '</a>' : '<b class="qd-mono">' + esc(num) + '</b>') +
                    ' <span class="qd-chip" data-tone="ok"><span class="qd-chip__dot"></span>Ref. ' + esc(num) + '</span>';
            } else {
                box.innerHTML = '<span class="qd-muted">' + (isCreate ? 'Sin referencia' : 'Sin referencia (pedido manual)') + '</span>';
            }
        }
        $$('[data-od-mirror="quote"]', form).forEach(function (m) {
            m.innerHTML = quoteRef ? (quoteRef.url ? '<a class="qd-link qd-mono" href="' + esc(quoteRef.url) + '" target="_blank" rel="noopener">' + esc(quoteRef.number || quoteRef.label) + '</a>' : '<b class="qd-mono">' + esc(quoteRef.number || quoteRef.label) + '</b>') : '<span class="qd-muted">Sin referencia</span>';
        });
        var fq = $('#odFlowQuote');
        if (fq) {
            fq.hidden = !quoteRef;
            var f = fq.querySelector('.qd-fstep__f'); if (f && quoteRef) f.textContent = quoteRef.number || quoteRef.label || '';
            if (quoteRef && quoteRef.url) fq.setAttribute('data-url', quoteRef.url);
        }
        var fa = $('#odFlowQuoteArr'); if (fa) fa.hidden = !quoteRef;
    }
    function paintTechs() {
        var box = $('#odTechs');
        if (!box) return;
        box.innerHTML = techs.length ? techs.map(function (t) {
                var nm = t.name || t.label || ('Usuario #' + t.id);
                return '<span class="qd-techchip od-techchip" role="listitem" title="' + esc(techCode(t.id) + ' · ' + nm) + '">' + esc(nm) +
                    (readonly ? '' : '<button type="button" class="od-techchip__x" data-od-tech-rm="' + esc(t.id) + '" aria-label="Quitar a ' + esc(nm) + '" title="Quitar a ' + esc(nm) + '">×</button>') + '</span>';
            }).join('')
            : '<span class="qd-techchips__none">Sin técnicos asignados' + (quoteRef && isCreate ? ' en la cotización de referencia' : '') + (readonly ? '' : ' · márcalos en la lista de técnicos') + '.</span>';
        paintTechList();
        var sn = $('#odSvcNote');
        if (sn) { sn.hidden = !serviceItems; sn.textContent = serviceItems ? serviceItems + (serviceItems === 1 ? ' partida de servicio de la cotización no entra' : ' partidas de servicio de la cotización no entran') + ' al pedido: se programan en Servicio técnico.' : ''; }
        var c = form.querySelector('[data-qd-tab="servicio"] [data-count]');
        if (c) { c.textContent = techs.length; c.hidden = !techs.length; }
    }
    // ---------- técnicos: lista de la ayuda F4 «technicians» (mismo patrón que quotes-techs.js) ----------
    var techRows = null, techLoading = false;
    var TECH_TONES = { ok: ['#15803d', '#e6f4ea'], warn: ['#a16207', '#fef3c7'], neu: ['#4b5563', '#f0f1f3'] };
    function techCode(id) { var x = String(id); while (x.length < 4) x = '0' + x; return 'U-' + x; }
    function hasTech(id) { return techs.some(function (t) { return Number(t.id) === Number(id); }); }
    function techAvailable(r) {
        if (r.available === false || r.available === 0) return false;
        if (r.available === true || r.available === 1) return true;
        return !r.status || r.status === 'Disponible';
    }
    function loadTechList() {
        if (techRows || techLoading || !$('#odTechList')) return;
        var u = f4Url('technicians');
        if (!u || !SAP.fetchJson) { techRows = []; paintTechList(); return; }
        if (quoteRef && quoteRef.id) u += (u.indexOf('?') > -1 ? '&' : '?') + 'quote_id=' + encodeURIComponent(quoteRef.id);
        techLoading = true;
        paintTechList();
        SAP.fetchJson(u).then(function (r) {
            techLoading = false;
            techRows = r.ok && r.data && r.data.rows ? r.data.rows : [];
            techRows.forEach(function (x) { techs.forEach(function (t) { if (Number(t.id) === Number(x.id) && !t.name) t.name = x.name || x.label; }); });
            if (!r.ok) status('No se pudo cargar la lista de técnicos.', 'bad');
            paintTechs();
        }, function () { techLoading = false; techRows = []; paintTechList(); status('No se pudo cargar la lista de técnicos: sin conexión.', 'bad'); });
    }
    function paintTechList() {
        var sec = $('#odTechList');
        if (!sec) return;
        var list = (techRows || []).slice(), seen = {};
        list.forEach(function (r) { seen[r.id] = 1; });
        techs.forEach(function (t) { if (!seen[t.id]) list.push({ id: t.id, code: techCode(t.id), name: t.name || ('Usuario #' + t.id), status: 'Inactivo', available: false, note: 'ya no aparece en la lista de técnicos activos' }); });
        var dispN = (techRows || []).filter(techAvailable).length;
        sec.querySelector('[data-qt-title]').textContent = 'Técnicos disponibles · ' + techs.length + (techs.length === 1 ? ' asignado' : ' asignados');
        sec.querySelector('[data-qt-sub]').textContent = techLoading || !techRows ? 'Cargando técnicos…'
            : dispN + ' de ' + techRows.length + ' disponibles hoy · los ocupados o inactivos no se pueden asignar' + (readonly ? ' · solo lectura' : '');
        var body = sec.querySelector('[data-qt-body]');
        if (!techRows) { body.innerHTML = '<tr><td colspan="7" class="qd-muted">Cargando técnicos…</td></tr>'; return; }
        if (!list.length) { body.innerHTML = '<tr><td colspan="7" class="qd-muted">No hay usuarios activos con rol de técnico.</td></tr>'; return; }
        body.innerHTML = list.map(function (r) {
            var on = hasTech(r.id), can = techAvailable(r);
            var st = r.status || (can ? 'Disponible' : 'No disponible');
            var tone = TECH_TONES[{ 'Disponible': 'ok', 'Ocupado': 'warn' }[st] || (can ? 'ok' : 'neu')];
            var name = r.name || r.label || ('Usuario #' + r.id);
            var tip = can ? (on ? name + ' · asignado · desmarca para quitarlo' : name + ' · marca para asignarlo')
                : name + ' · ' + st + (r.note ? ': ' + r.note : '') + (on ? ' · ya asignado: puedes quitarlo' : ' · no se puede asignar');
            var dis = readonly || (!can && !on);
            return '<tr class="' + (on ? 'is-on' : '') + '" title="' + esc(tip) + '">' +
                '<td class="qt-c"><input type="checkbox" data-od-tech-ck="' + esc(r.id) + '"' + (on ? ' checked' : '') + (dis ? ' disabled' : '') +
                    ' aria-label="' + esc((on ? 'Quitar a ' : 'Asignar a ') + name) + '"></td>' +
                '<td class="qt-key">' + esc(r.code || techCode(r.id)) + '</td><td class="qt-name">' + esc(name) + '</td>' +
                '<td>' + esc(r.position || '—') + '</td><td>' + esc(r.zone || '—') + '</td>' +
                '<td class="qt-r">' + esc(r.week === '' || r.week == null ? '—' : r.week) + '</td>' +
                '<td><span class="qt-st" style="color:' + tone[0] + ';background:' + tone[1] + '">' + esc(st) + '</span></td></tr>';
        }).join('');
    }
    function toggleTech(id, cb) {
        id = Number(id);
        if (readonly) { if (cb) cb.checked = hasTech(id); return; }
        var r = (techRows || []).filter(function (x) { return Number(x.id) === id; })[0] || { id: id, available: false };
        var on = hasTech(id), name = r.name || r.label || (techs.filter(function (t) { return Number(t.id) === id; })[0] || {}).name || ('Usuario #' + id);
        if (!on && !techAvailable(r)) {
            if (cb) cb.checked = false;
            status(name + ': ' + String(r.status || 'no disponible').toLowerCase() + ' · no se puede asignar', 'bad');
            return;
        }
        if (on) techs = techs.filter(function (t) { return Number(t.id) !== id; });
        else techs.push({ id: id, name: name });
        paintTechs();
        refresh();
        status((on ? 'Técnico quitado: ' : 'Técnico asignado: ') + name + ' · ' + techs.length + (techs.length === 1 ? ' asignado' : ' asignados') + ' · guarda para aplicarlo', 'info');
    }

    // ---------- «Generar servicio» (POST urls.service) ----------
    function generateService() {
        if (!U.service || isCreate) { status('Generar servicio: guarda primero el pedido', 'warn'); return; }
        if (busy) return;
        var go = function () {
            busy = true;
            status('Generando servicio técnico…', 'info');
            SAP.fetchJson(U.service, { method: 'POST', body: {} }).then(function (r) {
                busy = false;
                var d = r.data || {};
                if (r.ok && d.ok !== false) {
                    flash(d.message || 'Servicio técnico generado', d.created === false ? 'warn' : 'ok');
                    var url = window.location.href;
                    try { var uu = new URL(url); uu.searchParams.set('cab', 'servicio'); url = uu.toString(); } catch (e) {}
                    leave(url);
                    return;
                }
                var msg = d.message || 'No se pudo generar el servicio técnico.';
                if (d.errors) { var k = Object.keys(d.errors)[0]; if (k && d.errors[k] && d.errors[k][0]) msg = d.errors[k][0]; }
                status(msg, 'bad');
            }, function () { busy = false; status('Sin conexión: no se pudo generar el servicio técnico.', 'bad'); });
        };
        if (isDirty()) {
            SAP.confirm({ title: 'Tienes cambios sin guardar', message: 'El servicio se genera con lo guardado del pedido (cliente y técnicos). Guarda antes si cambiaste los técnicos.', confirmLabel: 'Generar de todos modos', cancelLabel: 'Seguir editando' })
                .then(function (ok) { if (ok) go(); });
        } else go();
    }

    function readTechs(src) {
        var list = src.service_technicians || src.technicians || [];
        if (!list.length && src.service_technician_ids) list = src.service_technician_ids.map(function (id) { return { id: id }; });
        return (list || []).map(function (t) { return typeof t === 'object' ? { id: t.id || t.user_id, name: t.name || t.label || '' } : { id: t, name: '' }; });
    }
    function onCustomer(row, userAction) {
        var params = row ? { customer_id: row.id } : {};
        f4Params('contact_id', params);
        f4Params('customer_purchase_order_id', params);
        if (userAction) {
            f4Set('contact_id', null, true);
            f4Set('customer_purchase_order_id', null, true);
            if (quoteRef && row && String(row.id) !== String(quoteRef.customer_id || row.id)) {
                status('Cambiaste el cliente: la referencia a ' + (quoteRef.number || 'la cotización') + ' se conserva; revisa que corresponda.', 'warn', { timeout: 7000 });
            } else if (row) status('Cliente: ' + row.label + ' · elige el contacto y la OC del cliente con F4', 'ok', { timeout: 5000 });
        }
        var rfc = $('#odRfcChip');
        if (rfc) { var v = (row && row.rfc) || (O.customer && String(O.customer.id) === String(row && row.id) ? O.customer.rfc : ''); rfc.textContent = v || 'Sin RFC'; rfc.hidden = !row; rfc.classList.toggle('is-bad', !v); }
    }
    /** Llena el documento con el estado prellenado de la cotización (urls.fromQuote). */
    function applyState(s, ref) {
        var cust = s.customer || (s.customer_id ? { id: s.customer_id, label: s.customer_name || ('Cliente #' + s.customer_id) } : null);
        var cr = rowOf(cust, ['label', 'name', 'company']);
        if (cr) { cr.rfc = cust.rfc || ''; f4Set('customer_id', cr, true); onCustomer(cr, false); }
        var con = s.contact || (s.contact_id ? { id: s.contact_id, label: s.contact_name || ('Contacto #' + s.contact_id) } : null);
        f4Set('contact_id', rowOf(con, ['label', 'name']), true);
        var po = s.customer_purchase_order || s.purchase_order || (s.customer_purchase_order_id ? { id: s.customer_purchase_order_id, label: s.po_number || ('OC #' + s.customer_purchase_order_id) } : null);
        f4Set('customer_purchase_order_id', rowOf(po, ['label', 'number', 'po_number', 'folio']), true);
        var wr = whRow(s.warehouse || null, s.warehouse_id);
        f4Set('warehouse_id', wr, true);
        if (dp('delivery_date')) SAP.datepicker.set(dp('delivery_date'), s.delivery_date || '', true);
        if (s.notes != null && !get('notes')) setInput('notes', s.notes);
        if (s.internal_note != null && !get('internal_note')) setInput('internal_note', s.internal_note);
        var q = s.quote || ref || null;
        if (q && (q.id || s.quote_id)) quoteRef = { id: q.id || s.quote_id, number: q.number || q.quote_number || q.label || '', url: q.url || q.show_url || quoteUrl(q.id || s.quote_id), customer_id: cust ? cust.id : null };
        serviceItems = Number(s.service_items) || 0;
        techs = readTechs(s);
        if (s.currency) { var cm = $('[data-od-mirror="currency"]'); if (cm) cm.textContent = s.currency; }
        items.replaceAll(s.items || []);
        paintQuoteRef(); paintTechs(); pushHeader();
        refresh();
    }

    // ---------- diálogo de inicio (Crear) ----------
    function startDialog() {
        var mode = 'ref', picked = null, h = null, loading = false;
        var box = document.createElement('div');
        box.className = 'od-start';
        function sumRows(r) {
            if (!r) return '';
            var tot = r.total_fmt || (r.total == null || r.total === '' ? '—' : (typeof r.total === 'number' ? money(r.total, r.currency) : '$' + r.total + (r.currency && r.currency !== 'MXN' ? ' ' + r.currency : '')));
            var rows = [['COTIZACIÓN', r.number || r.quote_number || r.label || r.id], ['CLIENTE', r.customer || r.customer_name || r.client || '—'],
                ['ACEPTADA', r.accepted_at ? dtxt(String(r.accepted_at).slice(0, 10)) : (r.date || '—')], ['TOTAL', tot]];
            if (r.lines != null) rows.push(['PARTIDAS', r.lines]);
            return '<div class="od-start__sum">' + rows.map(function (x) { return '<span class="qd-lf__l">' + esc(x[0]) + '</span><span>' + esc(x[1]) + '</span>'; }).join('') + '</div>';
        }
        function paint(err) {
            box.innerHTML =
                '<p class="od-start__q">¿De dónde sale el pedido?</p>' +
                '<div class="od-start__modes" role="radiogroup" aria-label="Origen del pedido">' +
                [['ref', 'Con referencia a cotización', 'Copia cliente, contacto, partidas, cantidades, precios, almacén, fechas de entrega y técnicos de una cotización aceptada.'],
                    ['sin', 'Sin referencia', 'Pedido manual: cliente y partidas desde cero.']].map(function (o) {
                    var on = mode === o[0];
                    return '<button type="button" class="od-mode' + (on ? ' is-on' : '') + '" role="radio" aria-checked="' + (on ? 'true' : 'false') + '" data-mode="' + o[0] + '"><span class="od-mode__dot"></span><span class="od-mode__t"><b>' + esc(o[1]) + '</b><span>' + esc(o[2]) + '</span></span></button>';
                }).join('') + '</div>' +
                (mode === 'ref'
                    ? '<div class="od-start__ref"><label class="qd-lf__l" for="odQuotePick">COTIZACIÓN <span class="qd-req">*</span></label>' +
                    '<span class="od-pick"><input type="text" id="odQuotePick" class="qd-in od-pick__in" readonly value="' + esc(picked ? (picked.label || picked.number || picked.id) : '') + '" placeholder="Elegir cotización aceptada… (F4)" aria-haspopup="dialog"' + (err ? ' aria-invalid="true"' : '') + '>' +
                    '<button type="button" class="sap-f4__btn od-pick__btn" data-od-pick aria-label="Buscar cotización (F4)" title="Buscar cotización aceptada (F4)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"></path></svg></button></span>' +
                    (picked ? sumRows(picked) : '') +
                    '<span class="qd-note' + (err ? ' qd-bad' : '') + '">' + esc(err || (picked ? 'Se copian cliente, contacto, partidas, cantidades, precios, almacén, fechas de entrega y técnicos. Después lo completas como una cotización.' : 'Elige la cotización de referencia: clic en el campo o F4. Las que ya tienen pedido aparecen inactivas y no se eligen.')) + '</span></div>'
                    : '<span class="qd-note">Pedido manual: eliges el cliente con F4 y capturas las partidas en la rejilla, igual que en una cotización.</span>') +
                '<span class="qd-muted od-start__keys">Enter continúa · Esc cancela</span>';
        }
        function pickQuote() {
            if (!SAP.f4) { paint('La ayuda de búsqueda (F4) no está disponible.'); return; }
            SAP.f4.open({
                title: 'Seleccionar cotización aceptada', url: f4Url('quotes'), multi: false, selected: picked ? [String(picked.id)] : [],
                onSelect: function (rows) { var r = rows && rows[0]; if (r && !r.inactive) { picked = r; paint(); } },
                onClose: function () { setTimeout(function () { var b = h && h.buttons.ok; if (b && picked) b.focus(); else { var i = $('#odQuotePick'); if (i) i.focus(); } }, 30); }
            });
        }
        function proceed() {
            if (loading) return false;
            if (mode === 'sin') {
                status('Pedido manual · elige el cliente con F4 y captura las partidas en la rejilla', 'info', { timeout: 6000 });
                setTimeout(function () { var d = $('#f4-customer_id-input'); if (d) try { d.focus(); } catch (x) {} }, 60);
                return true;
            }
            if (!picked) { paint('Elige la cotización de referencia: clic en el campo o F4.'); return false; }
            if (!U.fromQuote) { paint('La carga desde cotización no está disponible.'); return false; }
            loading = true;
            if (h && h.buttons.ok) { h.buttons.ok.disabled = true; h.buttons.ok.textContent = 'Cargando…'; }
            return loadFromQuote(picked).then(function (ok) {
                loading = false;
                if (h && h.buttons.ok) { h.buttons.ok.disabled = false; h.buttons.ok.textContent = 'Continuar'; }
                if (!ok.ok) { paint(ok.msg); return false; }
                return true;
            });
        }
        paint();
        h = SAP.dialog.open({
            title: 'Crear pedido', content: box, width: 620, className: 'od-startdlg', closeOnBackdrop: false,
            hint: 'Cómo nacen los pedidos: al aceptar una cotización B2B, o aquí con referencia a una cotización aceptada',
            buttons: [
                { id: 'cancel', label: 'Cancelar', onClick: function () { if (!isDirty()) leave(U.index); return true; } },
                { id: 'ok', label: 'Continuar', primary: true, onClick: function () { return proceed(); } }
            ]
        });
        box.addEventListener('click', function (e) {
            var m = e.target.closest('[data-mode]');
            if (m) { mode = m.getAttribute('data-mode'); paint(); var f = box.querySelector('[data-mode="' + mode + '"]'); if (f) f.focus(); return; }
            if (e.target.closest('[data-od-pick], #odQuotePick')) pickQuote();
        });
        box.addEventListener('keydown', function (e) {
            if (e.target.id === 'odQuotePick' && (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown'))) { e.preventDefault(); pickQuote(); return; }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                if (!e.target.closest('[data-mode]')) return;
                e.preventDefault(); mode = mode === 'ref' ? 'sin' : 'ref'; paint(); var f = box.querySelector('[data-mode="' + mode + '"]'); if (f) f.focus(); return;
            }
            if (e.key === 'Enter' && !e.target.closest('button')) { e.preventDefault(); if (e.target.id === 'odQuotePick' && !picked) pickQuote(); else h.buttons.ok.click(); }
        });
        setTimeout(function () { var f = box.querySelector('.od-mode.is-on'); if (f) f.focus(); }, 30);
    }
    function loadFromQuote(row) {
        status('Cargando la cotización ' + (row.number || row.label || '') + '…', 'info');
        return SAP.fetchJson(fillUrl(U.fromQuote, row.id, ['__QUOTE__', '__QUOTE_ID__', '{quote}'])).then(function (r) {
            var d = r.data || {};
            if (r.status === 409) {
                var m = d.message || 'Esta cotización ya tiene pedido.';
                var ou = d.order_url || (d.order && d.order.url);
                status(m, 'warn', ou ? { actions: [{ label: 'Abrir ' + ((d.order && d.order.order_number) || 'el pedido'), onClick: function () { leave(ou); } }] } : {});
                return { ok: false, msg: m };
            }
            if (!r.ok) { var m2 = d.message || ('No se pudo cargar la cotización (error ' + r.status + ').'); status(m2, 'bad'); return { ok: false, msg: m2 }; }
            var s = d.order || d.state || d;
            applyState(s, { id: row.id, number: row.number || row.quote_number || row.label, url: row.url || null });
            var n = (s.items || []).length;
            status('Pedido con referencia a ' + ((quoteRef && quoteRef.number) || row.label) + ' · se copiaron ' + n + (n === 1 ? ' partida' : ' partidas') + ', cliente, contacto, almacén y fechas · revisa y guarda', 'ok', { timeout: 8000 });
            return { ok: true };
        }, function () { status('No se pudo cargar la cotización: sin conexión', 'bad'); return { ok: false, msg: 'No se pudo conectar con el servidor.' }; });
    }

    // ---------- refresco general ----------
    function progress() {
        var ls = items.getLines(), q = 0, d = 0;
        ls.forEach(function (l) { q += Number(l.qty) || 0; d += Number(l.delivered) || 0; });
        return { qty: q, dlv: d, pct: q > 0 ? Math.round(d / q * 100) : 0 };
    }
    function refresh() {
        if (!form) return;
        pushHeader();
        var dirty = isDirty();
        var P = progress();
        var pc = $('#odDlvPct');
        if (pc) pc.textContent = isCreate ? '' : P.pct + ' % entregado';
        var bar = $('#odDlvBar'); if (bar) bar.style.width = P.pct + '%';
        $$('[data-od-k]').forEach(function (el) {
            var k = el.getAttribute('data-od-k');
            if (k === 'qty') el.textContent = P.qty;
            else if (k === 'dlv') el.textContent = P.dlv;
            else if (k === 'pen') el.textContent = Math.max(0, P.qty - P.dlv);
            else if (k === 'pct') el.textContent = P.pct + ' %';
        });
        if (baseline !== null && !readonly) {
            if (SAP.dirty && SAP.dirty.get() !== dirty) SAP.dirty.set(dirty);
            if (isEdit) {
                SAP.actions.setEnabled('save', dirty);
                SAP.actions.setEnabled('discard', dirty);
                var band = $('#odEditBand');
                if (band) {
                    var ch = changedList();
                    band.querySelector('[data-text]').textContent = dirty
                        ? ch.length + (ch.length === 1 ? ' cambio sin guardar: ' : ' cambios sin guardar: ') + ch.slice(0, 6).join(', ') + (ch.length > 6 ? '…' : '')
                        : 'Sin cambios · las partidas con entregas no se borran y su cantidad no baja de lo entregado.';
                    band.querySelector('[data-count]').hidden = !dirty;
                    band.classList.toggle('is-dirty', dirty);
                }
            } else {
                SAP.actions.setEnabled('discard', dirty);
            }
        }
        var chip = $('#odStatusChip');
        if (chip) {
            if (isCreate) { chip.querySelector('[data-text]').textContent = dirty ? 'Nuevo · sin guardar' : 'Nuevo'; chip.setAttribute('data-tone', 'warn'); }
            else {
                var s = statusOf(O.status);
                chip.querySelector('[data-text]').textContent = (O.status_label || s.label) + (dirty ? ' · editando' : '');
                chip.setAttribute('data-tone', dirty ? 'warn' : (O.status_tone || s.tone));
            }
        }
        updateDeliverAction();
        if (SAP.statusMeta) {
            var tot = items.getItems().reduce(function (a, i) { return i.unit_price == null ? a : a + (i.qty_ordered || 0) * i.unit_price * (1 - (i.discount_percent || 0) / 100); }, 0);
            SAP.statusMeta('Subtotal ' + money(tot) + ' · ' + P.pct + ' % entregado');
        }
    }

    // ---------- guardar ----------
    function save(draft, opts) {
        opts = opts || {};
        if (busy || readonly) return Promise.resolve(false);
        var E = validate(draft);
        showErrors(E);
        if (E.length) return Promise.resolve(false);
        if (isEdit && !isDirty() && !(draft && !O.is_draft)) { status('No hay cambios que guardar', 'info', { timeout: 4000 }); return Promise.resolve(true); }
        busy = true;
        status(draft ? 'Guardando borrador…' : 'Guardando…', 'info');
        var body = payload(draft);
        return SAP.fetchJson(isCreate ? U.store : U.update, { method: isCreate ? 'POST' : 'PUT', body: body }).then(function (r) {
            busy = false;
            return afterSave(r, draft, opts);
        }, function () {
            busy = false;
            banner('bad', '<b>No se guardó:</b> no se pudo conectar con el servidor. Revisa tu conexión e intenta de nuevo.');
            status('No se guardó: sin conexión con el servidor', 'bad');
            return false;
        });
    }
    function flash(msg, tone) { try { sessionStorage.setItem('ov2-flash', JSON.stringify({ msg: msg, tone: tone || 'ok' })); } catch (e) {} }
    function leave(url) { if (SAP.dirty) SAP.dirty.set(false); window.location.href = url; }
    function afterSave(r, draft, opts) {
        var d = r.data || {};
        if (r.status === 200 || r.status === 201) {
            var msg = d.message || ((draft ? 'Borrador guardado' : 'Pedido guardado') + (d.order_number ? ' · ' + d.order_number : '') + '.');
            if (opts.stay) { if (SAP.dirty) SAP.dirty.set(false); return true; }
            flash(msg + ' · ' + hhmm());
            // Se recarga: las partidas nuevas reciben su id y la situación se recalcula en el servidor.
            leave(isCreate ? (d.redirect || U.index) : window.location.href);
            return true;
        }
        if (r.status === 422) {
            var errs = d.errors || {}, E = [], perItem = [];
            Object.keys(errs).forEach(function (k) {
                var msg = (errs[k] || [])[0] || d.message;
                var m = k.match(/^items\.(\d+)(?:\.(\w+))?/);
                if (m) {
                    var col = { qty_ordered: 'qty', product_id: 'sku', warehouse_id: 'wh', delivery_date: 'lead', unit_price: 'price', name: 'name' }[m[2]] || 'qty';
                    perItem.push({ index: parseInt(m[1], 10), msg: String(msg).replace(/^Pos\. \d+:\s*/, ''), col: col });
                    E.push({ field: 'items', tab: 'items', msg: /^Pos\. /.test(msg) ? msg : 'Pos. ' + ((parseInt(m[1], 10) + 1) * 10) + ': ' + msg });
                    return;
                }
                var f = k === 'items' ? 'items' : (/^(service_)?technician_ids/.test(k) ? 'technician_ids' : k);
                var w = fieldWraps(f)[0];
                E.push({ field: f, tab: f === 'items' ? 'items' : (w ? (w.getAttribute('data-tab') || 'line') : 'line'), msg: msg });
            });
            if (perItem.length) items.markServerErrors(perItem);
            if (!E.length) E = [{ field: '', tab: 'line', msg: d.message || 'Revisa los datos.' }];
            showErrors(E);
            return false;
        }
        if (r.status === 409) { conflict(d); return false; }
        if (r.status === 403) {
            banner('bad', '<b>No se guardó:</b> ' + esc(d.message || 'Este pedido ya no se puede editar en su estado actual.'), U.show ? [{ label: 'Ver el pedido', onClick: function () { leave(U.show); } }] : []);
            status(d.message || 'No se puede editar', 'bad');
            setReadonly();
            return false;
        }
        if (r.status === 419) { banner('bad', '<b>No se guardó:</b> la sesión expiró. Copia tus cambios importantes y recarga la página.'); return false; }
        banner('bad', '<b>No se guardó:</b> ' + esc(d.message || ('error ' + r.status + ' del servidor')) + '.');
        status('No se guardó (error ' + r.status + ')', 'bad');
        return false;
    }
    function conflict(d) {
        var box = document.createElement('div');
        box.className = 'sap-ask';
        box.innerHTML = '<span class="sap-ask__icon" aria-hidden="true">!</span><div class="sap-ask__txt"><b>Alguien más guardó este pedido</b><span>' +
            esc(d.message || 'Otro usuario guardó el pedido (o registró una entrega) después de que lo abriste.') + ' «Recargar» trae su versión y descarta tus cambios; «Seguir editando» te deja aquí para copiar lo que necesites.</span></div>';
        SAP.dialog.open({
            title: 'Conflicto al guardar', content: box, layer: 'confirm', className: 'sap-dialog--ask', closeOnBackdrop: false,
            buttons: [{ id: 'stay', label: 'Seguir editando' }, { id: 'reload', label: 'Recargar', primary: true, onClick: function () { leave(window.location.href); } }]
        });
        banner('bad', '<b>No se guardó:</b> ' + esc(d.message || 'conflicto con otro usuario'), [{ label: 'Recargar', onClick: function () { leave(window.location.href); } }]);
        status('Conflicto: otro usuario guardó el pedido', 'bad');
    }
    function setReadonly() {
        readonly = true;
        root.setAttribute('data-readonly', '1');
        $$('input, textarea, select', form).forEach(function (i) { if (i.type !== 'hidden') i.disabled = true; });
        $$('[data-sap-f4]', form).forEach(function (w) { SAP.f4.field.setDisabled(w, true); });
        $$('[data-sap-dp]', form).forEach(function (w) { SAP.datepicker.setDisabled(w, true); });
        items.setEditable(false);
        ['save', 'save-draft', 'discard', 'ref'].forEach(function (id) { SAP.actions.setEnabled(id, false); });
        if (SAP.dirty) SAP.dirty.set(false);
    }

    // ---------- Registrar entrega ----------
    function canDeliver(line) {
        if (!isEdit || !O.id) return [false, 'Disponible al guardar el pedido'];
        if (!U.delivery) return [false, 'El registro de entregas no está disponible'];
        if (CAN.deliver === false || CAN.edit === false) return [false, 'Sin permiso para registrar entregas'];
        if (O.status === 'cancelado') return [false, 'El pedido está cancelado'];
        if (O.is_draft) return [false, 'El pedido es un borrador: guárdalo con «Guardar» antes de registrar entregas'];
        if (!line) return [false, 'Selecciona una posición'];
        if (!line.id) return [false, 'Pos. ' + line.pos + ' es nueva: guarda el pedido antes de registrar su entrega'];
        if (!(line.pending > 0)) return [false, 'Pos. ' + line.pos + ' no tiene pendiente'];
        return [true, ''];
    }
    function updateDeliverAction() {
        if (!isEdit) return;
        var l = items.selectedLine();
        var c = canDeliver(l);
        SAP.actions.setEnabled('deliver', c[0] && !readonly);
    }
    function dpMarkup(name, title, value) {
        var v = value || '';
        return '<span class="sap-dp" data-sap-dp data-name="' + name + '" data-title="' + esc(title) + '" data-required="1" aria-haspopup="dialog" aria-expanded="false">' +
            '<input type="text" class="sap-dp__display qd-in" data-dp-display readonly value="' + esc(dtxt(v)) + '" placeholder="dd mmm aaaa" autocomplete="off" aria-label="' + esc(title) + '" title="Clic, F4 o Alt+↓ abre el calendario">' +
            '<button type="button" class="sap-dp__btn" data-dp-open tabindex="-1" aria-label="Abrir calendario · ' + esc(title) + ' (F4)"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z"/></svg></button>' +
            '<input type="hidden" data-dp-value value="' + esc(v) + '"></span>';
    }
    function deliverDialog(line) {
        line = line || items.selectedLine();
        var c = canDeliver(line);
        if (!c[0]) { status('Registrar entrega: ' + c[1], 'warn'); return; }
        if (isDirty()) { status('Guarda los cambios antes de registrar una entrega: la entrega se registra sobre lo guardado', 'warn', { actions: [{ label: 'Guardar', onClick: function () { save(false); } }] }); return; }
        var T = today();
        var whs = CAT.warehouses || [];
        var defWh = line.effective_warehouse_id;
        var box = document.createElement('div');
        box.className = 'od-dlv';
        box.innerHTML =
            '<div class="od-dlv__pos"><b class="qd-mono">Pos. ' + esc(line.pos) + '</b> <span class="qd-mono">' + esc(line.sku || 'Libre') + '</span> <span>' + esc(line.name) + '</span></div>' +
            '<div class="od-dlv__nums"><span>Pedida <b>' + esc(line.qty) + '</b></span><span>Entregada <b>' + esc(line.delivered) + '</b></span><span>Pendiente <b>' + esc(line.pending) + ' ' + esc(line.um) + '</b></span></div>' +
            '<div class="od-dlv__grid">' +
            '<div class="qd-f" id="odDlvQtyW"><label class="qd-f__l" for="odDlvQty">Cantidad a entregar <span class="qd-req">*</span></label><input type="text" class="qd-in qd-r" id="odDlvQty" inputmode="numeric" value="' + esc(line.pending) + '" autocomplete="off" autofocus><span class="qd-muted">Máximo ' + esc(line.pending) + ' ' + esc(line.um) + ' (lo pendiente)</span></div>' +
            '<div class="qd-f" id="odDlvDateW"><label class="qd-f__l">Fecha <span class="qd-req">*</span></label>' + dpMarkup('delivered_on', 'Fecha de la entrega', T) + '<span class="qd-muted">Hoy o una fecha pasada; no se registran entregas futuras</span></div>' +
            '<div class="qd-f" id="odDlvRemW"><label class="qd-f__l" for="odDlvRem">Remisión</label><input type="text" class="qd-in qd-mono" id="odDlvRem" maxlength="40" placeholder="REM-…" autocomplete="off"></div>' +
            '<div class="qd-f" id="odDlvWhW"><label class="qd-f__l" for="odDlvWh">Almacén</label><select data-f4-select class="qd-in" id="odDlvWh">' +
            (whs.length ? whs.map(function (w) { return '<option value="' + esc(w.id) + '"' + (String(w.id) === String(defWh) ? ' selected' : '') + '>' + esc((w.code ? w.code + ' · ' : '') + (w.name || '')) + '</option>'; }).join('') : '<option value="' + esc(defWh || '') + '">' + esc(line.warehouse_code || 'Almacén de la posición') + '</option>') +
            '</select></div>' +
            '<div class="qd-f qd-f--wide"><label class="qd-f__l" for="odDlvNotes">Notas</label><textarea class="qd-ta" id="odDlvNotes" rows="2" maxlength="500" placeholder="Opcional: quién recibió, observaciones…"></textarea></div>' +
            '</div><div class="od-dlv__err qd-bad" id="odDlvErr" role="alert" hidden></div>' +
            '<span class="qd-muted">Al registrar, el estado del pedido cambia solo a Parcialmente entregado o Entregado. Enter registra · Esc cancela</span>';
        var h;
        function err(msg, id) {
            var e = box.querySelector('#odDlvErr');
            $$('.is-invalid', box).forEach(function (x) { x.classList.remove('is-invalid'); });
            if (!msg) { e.hidden = true; return; }
            e.textContent = msg; e.hidden = false;
            if (id) { var w = box.querySelector('#' + id); if (w) w.classList.add('is-invalid'); }
        }
        function submit() {
            var q = Number(String(box.querySelector('#odDlvQty').value).trim());
            var dv = SAP.datepicker.get(box.querySelector('[data-sap-dp]'));
            if (!(q > 0) || Math.round(q) !== q) { err('La cantidad debe ser un entero mayor a 0.', 'odDlvQtyW'); return false; }
            if (q > line.pending) { err('La cantidad no puede pasar de lo pendiente (' + line.pending + ' ' + line.um + ').', 'odDlvQtyW'); return false; }
            if (!dv) { err('Elige la fecha de la entrega.', 'odDlvDateW'); return false; }
            if (dv > T) { err('La fecha no puede ser futura (hoy es ' + dtxt(T) + ').', 'odDlvDateW'); return false; }
            err();
            var body = { quantity: q, delivered_on: dv, remision: box.querySelector('#odDlvRem').value.trim() || null, warehouse_id: parseInt(box.querySelector('#odDlvWh').value, 10) || null, notes: box.querySelector('#odDlvNotes').value.trim() || null };
            status('Registrando entrega de la pos. ' + line.pos + '…', 'info');
            return SAP.fetchJson(fillUrl(U.delivery, line.id, ['__ITEM__', '__ITEM_ID__', '{item}']), { method: 'POST', body: body }).then(function (r) {
                var d = r.data || {};
                if (r.status === 422) {
                    var es = d.errors || {}, k = Object.keys(es)[0];
                    err((k && es[k][0]) || d.message || 'Revisa los datos de la entrega.', k === 'quantity' ? 'odDlvQtyW' : (k === 'delivered_on' ? 'odDlvDateW' : null));
                    return false;
                }
                if (!r.ok) { err(d.message || ('No se registró (error ' + r.status + ').')); status(d.message || 'No se registró la entrega', 'bad'); return false; }
                afterDelivery(d, line, q);
                return true;
            }, function () { err('No se pudo conectar con el servidor.'); return false; });
        }
        h = SAP.dialog.open({
            title: 'Registrar entrega · ' + folio(), content: box, width: 560, className: 'od-dlvdlg', hint: 'Pos. ' + line.pos + ' · pendiente ' + line.pending + ' ' + line.um,
            buttons: [{ id: 'cancel', label: 'Cancelar' }, { id: 'ok', label: 'Registrar entrega', primary: true, onClick: function () { return submit(); } }]
        });
        box.addEventListener('sap:date-change', function (e) {
            var v = e.detail && e.detail.value;
            if (v && v > T) { SAP.datepicker.set(box.querySelector('[data-sap-dp]'), T, true); err('La fecha no puede ser futura: se dejó hoy (' + dtxt(T) + ').', 'odDlvDateW'); }
            else err();
        });
        box.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.tagName === 'INPUT' && !e.target.closest('[data-sap-dp]')) { e.preventDefault(); h.buttons.ok.click(); }
        });
    }
    function afterDelivery(d, line, q) {
        if (d.updated_at || (d.order && d.order.updated_at)) expected = d.updated_at || d.order.updated_at;
        var it = d.item || d.line || null;
        var applied = it ? items.applyServerItem(it) : false;
        var st = d.status || (d.order && d.order.status);
        if (st) {
            O.status = st;
            if (d.order && d.order.raw_status) O.raw_status = d.order.raw_status;
            var s = statusOf(st);
            O.status_label = d.status_label || (d.order && d.order.status_label) || s.label;
            O.status_tone = d.status_tone || (d.order && d.order.status_tone) || s.tone;
        }
        var msg = d.message || ('Entrega registrada · pos. ' + line.pos + ' · ' + q + ' ' + line.um + ' · estado: ' + (O.status_label || statusOf(O.status).label));
        if (!applied) { flash(msg); leave(window.location.href); return; }
        resetBaseline();
        refresh();
        status(msg, 'ok', { timeout: 8000 });
        if (SAP.toast) SAP.toast(msg, { tone: 'ok', title: 'Entrega registrada' });
    }

    // ---------- Cambiar estado ----------
    function statusDialog(preset) {
        if (!isEdit || !O.id || !U.status) { status('Cambiar estado: disponible al guardar el pedido', 'warn'); return; }
        if (isDirty()) { status('Guarda los cambios antes de cambiar el estado.', 'warn'); return; }
        var ls = items.getLines();
        var anyDl = ls.some(function (l) { return l.delivered > 0; });
        var allDl = ls.length > 0 && ls.every(function (l) { return l.pending === 0; });
        var cur = O.raw_status || O.status, to = preset || '', tried = false;
        var manual = CAT.manual_statuses || ['pendiente', 'en_preparacion', 'cancelado'];
        function disOf(k) {
            if (k === cur) return 'Estado actual';
            if (manual.indexOf(k) < 0) return 'Automático: se registra una entrega';
            if (cur === 'cancelado') return 'El pedido está cancelado';
            if (k === 'cancelado' && allDl) return 'Ya se entregó todo';
            if (anyDl && k !== 'cancelado') return 'Ya hay entregas: el estado lo calcula el sistema';
            return '';
        }
        var box = document.createElement('div');
        box.className = 'od-cs';
        function paint() {
            var why = box.querySelector('#odCsWhy');
            var whyV = why ? why.value : '';
            var errTxt = !to ? 'Elige el nuevo estado.' : (to === 'cancelado' && !whyV.trim() ? 'Escribe el motivo de la cancelación.' : '');
            box.innerHTML = '<div class="od-cs__list" role="radiogroup" aria-label="Nuevo estado">' + statuses().filter(function (s) { return s.key !== 'borrador'; }).map(function (s) {
                var dis = disOf(s.key), on = to === s.key;
                return '<button type="button" class="od-mode' + (on ? ' is-on' : '') + (dis ? ' is-dis' : '') + '" role="radio" aria-checked="' + (on ? 'true' : 'false') + '"' + (dis ? ' aria-disabled="true"' : '') + ' data-st="' + esc(s.key) + '" title="' + esc(dis || STATUS_SUB[s.key] || '') + '">' +
                    '<span class="od-mode__dot"></span><span class="od-mode__t"><b><span class="qd-chip" data-tone="' + esc(s.tone || 'neu') + '"><span class="qd-chip__dot"></span>' + esc(s.label) + '</span></b><span>' + esc(dis || STATUS_SUB[s.key] || '') + '</span></span></button>';
            }).join('') + '</div>' +
                (to === 'cancelado' ? '<div class="qd-f qd-f--wide' + (tried && !whyV.trim() ? ' is-invalid' : '') + '"><label class="qd-f__l" for="odCsWhy">Motivo de la cancelación <span class="qd-req">*</span></label><textarea class="qd-ta" id="odCsWhy" rows="3" maxlength="500" placeholder="Por qué se cancela: el cliente desistió, cambio de alcance…">' + esc(whyV) + '</textarea></div>' : '') +
                (tried && errTxt ? '<div class="qd-bad" role="alert">' + esc(errTxt) + '</div>' : '') +
                '<span class="qd-muted">«Parcialmente entregado» y «Entregado» los calcula el sistema con las entregas registradas.</span>';
            if (h && h.buttons.ok) {
                h.buttons.ok.textContent = to === 'cancelado' ? 'Cancelar pedido' : 'Cambiar estado';
                h.buttons.ok.classList.toggle('sap-btn--danger', to === 'cancelado');
                h.buttons.ok.classList.toggle('sap-btn--filled', to === 'cancelado');
            }
        }
        var h = SAP.dialog.open({
            title: 'Cambiar estado · ' + folio(), content: box, width: 520, className: 'od-csdlg', hint: 'Actual: ' + (O.status_label || statusOf(cur).label),
            buttons: [{ id: 'cancel', label: 'Cerrar' }, { id: 'ok', label: 'Cambiar estado', primary: true, onClick: function () { return submit(); } }]
        });
        paint();
        function submit() {
            tried = true;
            var why = box.querySelector('#odCsWhy');
            var reason = why ? why.value.trim() : '';
            if (!to || (to === 'cancelado' && !reason)) { paint(); var w = box.querySelector('#odCsWhy'); if (w) w.focus(); return false; }
            status('Cambiando el estado…', 'info');
            return SAP.fetchJson(U.status, { method: 'POST', body: { status: to, reason: reason || null } }).then(function (r) {
                var d = r.data || {};
                if (!r.ok) {
                    var es = d.errors || {}, k = Object.keys(es)[0];
                    status((k && es[k][0]) || d.message || 'No se pudo cambiar el estado.', 'bad');
                    return false;
                }
                flash(d.message || ('Estado cambiado · ' + folio() + ' · ' + statusOf(cur).label + ' → ' + statusOf(to).label), to === 'cancelado' ? 'warn' : 'ok');
                leave(window.location.href);
                return true;
            }, function () { status('No se pudo cambiar el estado: sin conexión', 'bad'); return false; });
        }
        box.addEventListener('click', function (e) {
            var b = e.target.closest('[data-st]');
            if (!b) return;
            var k = b.getAttribute('data-st'), dis = disOf(k);
            if (dis) { status(statusOf(k).label + ': ' + dis.toLowerCase(), 'info'); return; }
            to = k; tried = false; paint();
            var w = box.querySelector('#odCsWhy'); if (w) w.focus(); else { var f = box.querySelector('[data-st="' + k + '"]'); if (f) f.focus(); }
        });
    }

    // ---------- descartar ----------
    function discard() {
        SAP.confirm(isCreate
            ? { title: '¿Descartar el pedido nuevo?', message: 'No se ha guardado nada: se pierden la referencia, las partidas y la cabecera.', confirmLabel: 'Descartar', cancelLabel: 'Seguir editando', danger: true }
            : { title: '¿Descartar los cambios de ' + folio() + '?', message: 'El pedido regresa a lo último que guardaste.' + (changedList().length ? ' Se pierden ' + changedList().length + ' cambios.' : ''), confirmLabel: 'Descartar', cancelLabel: 'Seguir editando', danger: true }
        ).then(function (ok) { if (ok) leave(isCreate ? (U.create || window.location.href.split('?')[0]) : window.location.href); });
    }

    // ---------- eventos ----------
    function wire() {
        form.addEventListener('sap:f4-change', function (e) {
            var w = e.target.closest('[data-sap-f4]');
            if (!w) return;
            var name = w.getAttribute('data-name'), row = e.detail && e.detail.rows && e.detail.rows[0];
            if (name === 'customer_id') onCustomer(row || null, true);
            if (name === 'warehouse_id' && row) status('Almacén de la cabecera: ' + row.label + ' · las posiciones sin almacén propio lo toman', 'info', { timeout: 5000 });
            refresh();
        });
        form.addEventListener('sap:date-change', function () { refresh(); });
        var t = null;
        form.addEventListener('input', function () { clearTimeout(t); t = setTimeout(refresh, 150); });
        form.addEventListener('click', function (e) {
            var tab = e.target.closest('[data-qd-tab]');
            if (tab) { showTab(tab.getAttribute('data-qd-tab')); return; }
            var step = e.target.closest('.qd-fstep');
            if (step) {
                if (step.getAttribute('data-url') && (e.ctrlKey || e.metaKey)) { window.open(step.getAttribute('data-url'), '_blank'); return; }
                unfoldHead(); showTab(step.getAttribute('data-tab')); return;
            }
            if (e.target.closest('#odHeadToggle')) { toggleHead(); return; }
            var a = e.target.closest('[data-od-act]');
            if (a) {
                var x = a.getAttribute('data-od-act');
                if (x === 'status') statusDialog();
                else if (x === 'ref') refAction();
                else if (x === 'deliver') deliverDialog();
                else if (x === 'service') generateService();
                return;
            }
            var rm = e.target.closest('[data-od-tech-rm]');
            if (rm) { toggleTech(rm.getAttribute('data-od-tech-rm')); return; }
        });
        form.addEventListener('change', function (e) {
            var ck = e.target.closest('[data-od-tech-ck]');
            if (ck) toggleTech(ck.getAttribute('data-od-tech-ck'), ck);
        });
        form.addEventListener('keydown', function (e) {
            var tab = e.target.closest('[data-qd-tab]');
            if (!tab) return;
            var all = $$('[data-qd-tab]', form);
            var i = all.indexOf(tab), n = null;
            if (e.key === 'ArrowRight') n = all[(i + 1) % all.length];
            else if (e.key === 'ArrowLeft') n = all[(i - 1 + all.length) % all.length];
            if (n) { e.preventDefault(); n.focus(); showTab(n.getAttribute('data-qd-tab')); }
        });
        document.addEventListener('sap:action', function (e) {
            var id = e.detail.id, menu = e.detail.menuId;
            if (id === 'save') save(false);
            else if (id === 'save-draft') save(true);
            else if (id === 'discard') discard();
            else if (id === 'deliver') deliverDialog();
            else if (id === 'status') statusDialog(menu || '');
            else if (id === 'ref') refAction();
            else if (id === 'service') generateService();
        });
        if (SAP.dirty) SAP.dirty.onSave(function () { return save(true, { stay: true }); });
        if (SAP.dirty && SAP.dirty.onLeave) SAP.dirty.onLeave(function () {
            if (isCreate) return { title: 'Tienes cambios sin guardar', message: 'Si sales ahora se pierde lo que capturaste en el pedido. Guárdalo antes con «Guardar borrador» o sigue editando.' };
            var n = Math.max(changedList().length, 1);
            return { title: 'Tienes cambios sin guardar', message: 'Si sales de ' + folio() + ' se pierden ' + n + (n === 1 ? ' cambio' : ' cambios') + '. Guárdalos antes con «Guardar» o sigue editando.' };
        });
    }
    function refAction() {
        if (!isCreate || readonly) return;
        if (items.count() || get('customer_id')) {
            SAP.confirm({ title: '¿Cambiar la referencia?', message: 'Lo capturado (cliente, partidas y cabecera) se reemplaza con lo de la cotización que elijas.', confirmLabel: 'Elegir referencia', cancelLabel: 'Seguir editando' })
                .then(function (ok) { if (ok) startDialog(); });
        } else startDialog();
    }

    // ---------- inicio ----------
    function init() {
        root = $('#odRoot');
        form = $('#odForm');
        if (!root || !form) return;
        readonly = root.getAttribute('data-readonly') === '1';
        var itemsEl = document.querySelector('[data-ov2-items]');
        var wh0 = whRow(O.warehouse || null, O.warehouse_id);
        if (window.OrdersItems && itemsEl) {
            try {
                items = window.OrdersItems.mount(itemsEl, {
                    items: O.items || [], editable: !readonly, currency: O.currency || 'MXN', f4Url: U.f4, warehouses: CAT.warehouses || [],
                    productUrl: U.product || itemsEl.getAttribute('data-product-url') || '',
                    warehouse_id: wh0 ? wh0.id : null, warehouse_code: wh0 ? wh0.code : '', generalDate: O.delivery_date || '', cancelled: O.status === 'cancelado',
                    canDeliver: isEdit ? canDeliver : null,
                    onDeliver: function (l) { deliverDialog(l); }
                });
            } catch (err) { if (window.console) console.error(err); items = null; }
        }
        if (!items) items = stubItems();
        var q = O.quote || null;
        if (q || O.quote_id) quoteRef = { id: (q && q.id) || O.quote_id, number: (q && (q.number || q.quote_number || q.label)) || '', url: (q && (q.url || q.show_url)) || quoteUrl((q && q.id) || O.quote_id), customer_id: O.customer_id || (O.customer && O.customer.id) };
        serviceItems = Number(O.service_items) || 0;
        techs = readTechs(O);
        items.onChange(function () { refresh(); });
        items.onSelect(function () { updateDeliverAction(); });
        wire();
        var sel = form.querySelector('[data-qd-tab][aria-selected="true"]');
        showTab(sel ? sel.getAttribute('data-qd-tab') : 'comercial');
        var cust = f4Row('customer_id');
        onCustomer(cust ? { id: cust.id, label: cust.label, rfc: O.customer ? O.customer.rfc : '' } : null, false);
        paintQuoteRef(); paintTechs();
        if (readonly) setReadonly();
        refresh();
        resetBaseline();
        if (SAP.dirty) SAP.dirty.set(false);
        refresh();
        try {
            var fl = JSON.parse(sessionStorage.getItem('ov2-flash') || 'null');
            if (fl && fl.msg) { sessionStorage.removeItem('ov2-flash'); status(fl.msg, fl.tone || 'ok'); if (SAP.toast) SAP.toast(fl.msg, { tone: fl.tone || 'ok' }); }
        } catch (e) {}
        if (isEdit && O.status === 'cancelado' && O.cancel_reason) status('Pedido cancelado · motivo: ' + O.cancel_reason, 'warn');
        if (DOC.notice) status(DOC.notice, 'warn');
        if (isCreate && !readonly) {
            // ?cotizacion=ID: el servidor puede precargar el pedido (order.items) o pedir la carga (preload_quote_id).
            var pre = DOC.preload_quote_id || DOC.preload_quote || null;
            if (pre && !items.count()) loadFromQuote(typeof pre === 'object' ? pre : { id: pre });
            else if (!items.count() && !get('customer_id')) startDialog();
        }
    }

    SAP.ordersDoc = { save: save, refresh: refresh, showTab: showTab, payload: payload, items: function () { return items; }, startDialog: startDialog };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
