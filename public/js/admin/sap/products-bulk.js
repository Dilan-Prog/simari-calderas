/*
 * Productos v2 (vista SAP) — diálogo «Editar en lote».
 *
 * Se abre con la acción `bulk-edit` (evento `sap:action`) usando SAP.selection.
 * 1. Trae los valores actuales (products-v2.bulk-values).
 * 2. Cada campo arranca en «Mantener»; el usuario elige un modo y un valor (lupa F4 donde aplica).
 * 3. Calcula el valor final de cada producto en el navegador (Fijar, +%, −%, +$, Agregar/Quitar/
 *    Reemplazar etiquetas…) y muestra la vista previa antes → después con el margen.
 * 4. «Aplicar a N productos» guarda con el editor en lote existente (admin.products.bulk.save) y las
 *    categorías adicionales con products-v2.bulk-categories.
 * Deshacer el lote queda para una fase posterior.
 */
(function () {
    'use strict';
    if (window.SAP_BULK) return;

    var cfgEl = function () { return document.getElementById('sapBulkConfig'); };

    var UNITS = [['pieza', 'Pieza'], ['juego', 'Juego'], ['kit', 'Kit'], ['metro', 'Metro'], ['kg', 'Kilogramo'], ['litro', 'Litro']];
    var AVAIL = [['available', 'Disponible'], ['on_order', 'Sobre pedido'], ['out_of_stock', 'Agotado']];
    var CURR = [['MXN', 'MXN · Peso mexicano'], ['USD', 'USD · Dólar estadounidense']];

    var FIELDS = [
        { key: 'material_type_id', section: 'Clasificación', label: 'Tipo de material', kind: 'f4', entity: 'material-types', labelKey: 'material_type_label', needs: 'material_types' },
        { key: 'brand_id', section: 'Clasificación', label: 'Marca', kind: 'f4', entity: 'brands', labelKey: 'brand_label' },
        { key: 'category_id', section: 'Clasificación', label: 'Categoría principal', kind: 'f4', entity: 'categories', labelKey: 'category_label' },
        { key: 'additional_categories', section: 'Clasificación', label: 'Categorías adicionales', kind: 'multi', entity: 'categories' },
        { key: 'tags', section: 'Clasificación', label: 'Etiquetas', kind: 'multi', entity: 'tags', allowCreate: true },
        { key: 'supplier_id', section: 'Clasificación', label: 'Proveedor principal', kind: 'f4', entity: 'suppliers', labelKey: 'supplier_label' },
        { key: 'currency', section: 'Precio e inventario', label: 'Moneda', kind: 'select', options: CURR },
        { key: 'price', section: 'Precio e inventario', label: 'Precio de venta', kind: 'money' },
        { key: 'cost', section: 'Precio e inventario', label: 'Costo', kind: 'money' },
        { key: 'stock_unit', section: 'Precio e inventario', label: 'Unidad', kind: 'select', options: UNITS },
        { key: 'availability', section: 'Precio e inventario', label: 'Disponibilidad', kind: 'select', options: AVAIL },
        { key: 'lead_time_text', section: 'Precio e inventario', label: 'Tiempo de entrega', kind: 'text', max: 150 },
        { key: 'is_active', section: 'Visibilidad', label: 'Activo', kind: 'tri' },
        { key: 'publish_on_website', section: 'Visibilidad', label: 'Publicar en sitio web', kind: 'tri' },
        { key: 'show_in_merchant_center', section: 'Visibilidad', label: 'Google Merchant Center', kind: 'tri' },
        { key: 'is_featured', section: 'Visibilidad', label: 'Destacado', kind: 'tri' },
        { key: 'is_new', section: 'Visibilidad', label: 'Nuevo', kind: 'tri' },
        { key: 'is_recommended', section: 'Visibilidad', label: 'Recomendado', kind: 'tri' },
        { key: 'accepts_msi', section: 'Visibilidad', label: 'Meses sin intereses', kind: 'tri' }
    ];

    var MODES = {
        f4: [['keep', 'Mantener'], ['set', 'Cambiar']],
        select: [['keep', 'Mantener'], ['set', 'Cambiar']],
        multi: [['keep', 'Mantener'], ['add', 'Agregar'], ['remove', 'Quitar'], ['replace', 'Reemplazar']],
        money: [['keep', 'Mantener'], ['set', 'Fijar'], ['pct_up', '+ %'], ['pct_down', '− %'], ['add', '+ $']],
        text: [['keep', 'Mantener'], ['set', 'Cambiar'], ['blank', 'En blanco']]
    };

    // ---------- utilidades ----------
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function el(tag, attrs, html) {
        var n = document.createElement(tag);
        if (attrs) Object.keys(attrs).forEach(function (k) {
            if (attrs[k] === null || attrs[k] === undefined || attrs[k] === false) return;
            if (k === 'text') n.textContent = attrs[k];
            else n.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
        });
        if (html != null) n.innerHTML = html;
        return n;
    }
    function money(n) {
        if (n === null || n === undefined || isNaN(n)) return '—';
        return '$' + Number(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function round2(n) { return Math.round((Number(n) + Number.EPSILON) * 100) / 100; }
    function parseNum(s) {
        if (s === null || s === undefined) return NaN;
        var t = String(s).replace(/[$,\s]/g, '');
        if (t === '' || !/^-?\d*\.?\d+$/.test(t)) return NaN;
        return parseFloat(t);
    }
    function labelOf(options, v) {
        for (var i = 0; i < options.length; i++) if (options[i][0] === v) return options[i][1];
        return v == null || v === '' ? '—' : String(v);
    }
    function yesNo(b) { return b ? 'Sí' : 'No'; }
    function fold(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }
    function status(msg, tone, opts) {
        if (window.SAP && SAP.status) SAP.status(msg, tone, opts || {});
        else if (tone === 'bad') window.alert(msg);
    }
    function request(url, opts) {
        if (window.SAP && SAP.fetchJson) return SAP.fetchJson(url, opts);
        opts = opts || {};
        var c = cfgEl();
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': c ? c.dataset.csrf : '' };
        var body = opts.body;
        if (body && typeof body !== 'string') { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
        return fetch(url, { method: opts.method || 'GET', headers: headers, body: body, credentials: 'same-origin' })
            .then(function (r) { return r.text().then(function (t) { var d = null; try { d = t ? JSON.parse(t) : null; } catch (e) { d = { message: t }; } return { ok: r.ok, status: r.status, data: d }; }); });
    }

    // ---------- estado ----------
    var S = null; // {products, ivaRate, hasMaterialTypes, state:{key:{mode,value,label,values:[{id,label}],input,error}}, handle}

    function initialState() {
        var st = {};
        FIELDS.forEach(function (f) {
            st[f.key] = { mode: 'keep', value: null, label: '', values: [], input: '', error: null };
        });
        return st;
    }

    function currentSummary(f) {
        var ps = S.products;
        if (!ps.length) return '—';
        var vals = ps.map(function (p) { return displayValue(f, p, p[f.key]); });
        var first = vals[0];
        for (var i = 1; i < vals.length; i++) if (vals[i] !== first) return '‹ varios ›';
        return first;
    }

    function displayValue(f, p, v) {
        switch (f.kind) {
            case 'f4': return (f.labelKey && p && v === p[f.key] ? p[f.labelKey] : null) || (v ? '#' + v : '—');
            case 'select': return labelOf(f.options, v);
            case 'money': return money(v);
            case 'tri': return yesNo(!!v);
            case 'multi':
                if (f.key === 'tags') return (v || []).length ? v.join(', ') : '—';
                return (v || []).length ? v.map(function (c) { return c.label; }).join(', ') : '—';
            default: return v == null || v === '' ? '—' : String(v);
        }
    }

    // ---------- validación por campo ----------
    function validate(f) {
        var s = S.state[f.key];
        s.error = null;
        if (s.mode === 'keep') return;
        if (f.kind === 'f4' && s.value == null) s.error = 'Elige un valor con la lupa (F4) o regresa a «Mantener».';
        if (f.kind === 'select' && !s.value) s.error = 'Elige un valor o regresa a «Mantener».';
        if (f.kind === 'multi' && s.mode !== 'replace' && !s.values.length) s.error = 'Elige al menos un valor con la lupa (F4) o regresa a «Mantener».';
        if (f.kind === 'text' && s.mode === 'set') {
            if (!s.input.trim()) s.error = 'Escribe el texto o usa «En blanco».';
            else if (s.input.length > (f.max || 150)) s.error = 'Máximo ' + (f.max || 150) + ' caracteres.';
        }
        if (f.kind === 'money') {
            var n = parseNum(s.input);
            if (isNaN(n)) s.error = 'No es un número válido.';
            else if (s.mode === 'set' && n < 0) s.error = 'No es un número válido.';
            else if (s.mode === 'pct_up' && (n < 0.1 || n > 100)) s.error = 'El porcentaje debe ser de 0.1 a 100.';
            else if (s.mode === 'pct_down' && (n < 0.1 || n > 90)) s.error = 'El porcentaje debe ser de 0.1 a 90.';
            else if (s.mode === 'add' && n <= 0) s.error = 'El importe debe ser mayor a 0.';
        }
    }

    // ---------- cálculo por producto ----------
    function applyMoney(s, before) {
        var n = parseNum(s.input);
        var b = before == null ? 0 : Number(before);
        switch (s.mode) {
            case 'set': return round2(n);
            case 'pct_up': return round2(b * (1 + n / 100));
            case 'pct_down': return round2(b * (1 - n / 100));
            case 'add': return round2(b + n);
        }
        return before;
    }

    function computeProduct(p) {
        var out = { changes: [], notes: [], warn: [], after: {} };
        var st = S.state;
        var finalCategory = st.category_id.mode === 'set' && st.category_id.value != null ? Number(st.category_id.value) : p.category_id;
        var finalAvailability = st.availability.mode === 'set' && st.availability.value ? st.availability.value : p.availability;

        FIELDS.forEach(function (f) {
            var s = st[f.key];
            if (s.mode === 'keep' || s.error) return;
            if (f.needs === 'material_types' && !S.hasMaterialTypes) return;
            var before = p[f.key];
            var after = before;
            var beforeText, afterText;

            if (f.kind === 'f4') {
                after = Number(s.value);
                beforeText = displayValue(f, p, before);
                afterText = s.label || ('#' + after);
            } else if (f.kind === 'select') {
                after = s.value;
                beforeText = labelOf(f.options, before);
                afterText = labelOf(f.options, after);
            } else if (f.kind === 'tri') {
                after = s.mode === 'yes';
                beforeText = yesNo(!!before);
                afterText = yesNo(after);
            } else if (f.kind === 'money') {
                after = applyMoney(s, before);
                beforeText = money(before);
                afterText = money(after);
            } else if (f.kind === 'text') {
                after = s.mode === 'blank' ? null : s.input.trim();
                beforeText = before || '—';
                afterText = after || '—';
                if (f.key === 'lead_time_text' && after && finalAvailability !== 'on_order') {
                    out.notes.push('Tiempo de entrega: no aplica (solo productos «Sobre pedido»).');
                    return;
                }
            } else if (f.kind === 'multi' && f.key === 'tags') {
                var cur = (before || []).slice();
                var chosen = s.values.map(function (v) { return String(v.label || v.id).trim(); }).filter(Boolean);
                if (s.mode === 'add') {
                    chosen.forEach(function (t) { if (!cur.some(function (c) { return fold(c) === fold(t); })) cur.push(t); });
                    after = cur;
                } else if (s.mode === 'remove') {
                    after = cur.filter(function (c) { return !chosen.some(function (t) { return fold(c) === fold(t); }); });
                } else {
                    var seen = {};
                    after = chosen.filter(function (t) { var k = fold(t); if (seen[k]) return false; seen[k] = 1; return true; });
                }
                beforeText = (before || []).join(', ') || '—';
                afterText = after.join(', ') || '—';
                if (beforeText === afterText) return;
            } else if (f.kind === 'multi') {
                var curIds = (before || []).map(function (c) { return Number(c.id); });
                var labels = {};
                (before || []).forEach(function (c) { labels[c.id] = c.label; });
                s.values.forEach(function (v) { labels[v.id] = v.label; });
                var ids = s.values.map(function (v) { return Number(v.id); });
                var res;
                if (s.mode === 'add') res = curIds.concat(ids.filter(function (i) { return curIds.indexOf(i) === -1; }));
                else if (s.mode === 'remove') res = curIds.filter(function (i) { return ids.indexOf(i) === -1; });
                else res = ids.slice();
                if (res.indexOf(finalCategory) !== -1) {
                    res = res.filter(function (i) { return i !== finalCategory; });
                    if (s.mode !== 'remove') out.notes.push('Categorías adicionales: se omitió la principal.');
                }
                after = res.map(function (i) { return { id: i, label: labels[i] || ('#' + i) }; });
                beforeText = (before || []).map(function (c) { return c.label; }).join(', ') || '—';
                afterText = after.map(function (c) { return c.label; }).join(', ') || '—';
                if (beforeText === afterText) return;
            }

            if (f.kind !== 'multi' && String(after) === String(before) && !(f.kind === 'money' && Number(after) !== Number(before))) return;
            out.after[f.key] = after;
            out.changes.push({ key: f.key, label: f.label, before: beforeText, after: afterText });
        });

        var price = out.after.hasOwnProperty('price') ? out.after.price : p.price;
        var cost = out.after.hasOwnProperty('cost') ? out.after.cost : p.cost;
        out.marginBefore = margin(p.price, p.cost, p.price_includes_tax);
        out.marginAfter = margin(price, cost, p.price_includes_tax);
        if (price != null && cost != null && Number(price) < Number(cost) && (out.after.hasOwnProperty('price') || out.after.hasOwnProperty('cost'))) {
            out.warn.push('El precio queda por debajo del costo.');
        }
        if (st.currency.mode === 'set' && out.after.hasOwnProperty('currency')) {
            out.notes.push('Cambiar la moneda no convierte los importes.');
        }
        return out;
    }

    function margin(price, cost, includesTax) {
        if (price == null || cost == null || Number(price) <= 0) return null;
        var rate = (S.ivaRate || 16) / 100;
        var base = includesTax ? Number(price) / (1 + rate) : Number(price);
        if (base <= 0) return null;
        return (base - Number(cost)) / base * 100;
    }
    function marginText(m) { return m == null ? '—' : m.toFixed(1) + ' %'; }
    function marginTone(m) { return m == null ? '' : (m < 15 ? 'bad' : (m < 30 ? 'warn' : 'ok')); }

    // ---------- UI ----------
    function open() {
        var c = cfgEl();
        if (!c) return;
        if (c.dataset.canEdit !== '1') { status('Tu rol no puede editar productos.', 'warn'); return; }
        var ids = window.SAP && SAP.selection ? SAP.selection.get() : [];
        if (!ids || !ids.length) { status('Elige al menos un producto para editar en lote.', 'warn'); return; }

        status('Cargando ' + ids.length + ' productos…', 'info');
        var qs = ids.map(function (id) { return 'ids[]=' + encodeURIComponent(id); }).join('&');
        request(c.dataset.valuesUrl + '?' + qs).then(function (r) {
            if (!r.ok) { status((r.data && r.data.message) || 'No se pudieron cargar los productos.', 'bad'); return; }
            S = {
                products: r.data.products || [],
                ivaRate: r.data.iva_rate || 16,
                hasMaterialTypes: !!r.data.material_types,
                state: initialState(),
                handle: null
            };
            if (!S.products.length) { status('Los productos elegidos ya no existen.', 'warn'); return; }
            status('', 'info');
            render();
        });
    }

    function render() {
        var root = el('div', { class: 'sap-bulk' });
        var head = el('div', { class: 'sap-bulk__skus' });
        var skus = S.products.map(function (p) { return p.sku; });
        head.innerHTML = '<strong>' + S.products.length + ' productos:</strong> ' + esc(skus.slice(0, 12).join(', ')) + (skus.length > 12 ? ' y ' + (skus.length - 12) + ' más' : '') +
            '<span class="sap-bulk__hint">Todo empieza en «Mantener». «‹ varios ›» = los productos tienen valores distintos. El SKU no se edita en lote.</span>';
        root.appendChild(head);

        var form = el('div', { class: 'sap-bulk__form' });
        var section = null;
        FIELDS.forEach(function (f) {
            if (f.needs === 'material_types' && !S.hasMaterialTypes) return;
            if (f.section !== section) {
                section = f.section;
                form.appendChild(el('div', { class: 'sap-bulk__section', text: section }));
            }
            form.appendChild(renderRow(f));
        });
        root.appendChild(form);

        var preview = el('div', { class: 'sap-bulk__preview', 'data-bulk-preview': '1' });
        root.appendChild(preview);

        var buttons = [
            { id: 'cancel', label: 'Cancelar' },
            { id: 'apply', label: 'Aplicar a ' + S.products.length + ' productos', primary: true, disabled: true, onClick: function () { return apply(); } }
        ];
        if (window.SAP && SAP.dialog) {
            S.handle = SAP.dialog.open({
                title: 'Editar ' + S.products.length + ' productos en lote',
                hint: '* Modos +%, −%, +$, Quitar y Reemplazar: cambios por producto',
                content: root, width: 'min(1040px, calc(100vw - 48px))', buttons: buttons,
                className: 'sap-dialog--bulk', closeOnBackdrop: false,
                onClose: function () { S = null; }
            });
        } else {
            S.handle = fallbackDialog(root, buttons);
        }
        refresh();
    }

    function fallbackDialog(content, buttons) {
        var back = el('div', { class: 'sap-bulk-fallback' });
        var box = el('div', { class: 'sap-bulk-fallback__box' });
        box.appendChild(el('h2', { text: 'Editar ' + S.products.length + ' productos en lote' }));
        box.appendChild(content);
        var foot = el('div', { class: 'sap-bulk-fallback__foot' });
        var handle = { el: box, buttons: {}, close: function () { if (back.parentNode) back.parentNode.removeChild(back); S = null; } };
        buttons.forEach(function (b) {
            var btn = el('button', { type: 'button', class: 'sap-btn' + (b.primary ? ' sap-btn--primary' : '') });
            btn.textContent = b.label;
            if (b.disabled) btn.disabled = true;
            btn.addEventListener('click', function () {
                var res = b.onClick ? b.onClick(handle) : undefined;
                if (res && res.then) res.then(function (v) { if (v !== false) handle.close(); });
                else if (res !== false) handle.close();
            });
            handle.buttons[b.id] = btn;
            foot.appendChild(btn);
        });
        box.appendChild(foot);
        back.appendChild(box);
        document.body.appendChild(back);
        return handle;
    }

    function renderRow(f) {
        var s = S.state[f.key];
        var row = el('div', { class: 'sap-bulk__row', 'data-field': f.key });
        row.appendChild(el('label', { class: 'sap-bulk__label', text: f.label }));
        row.appendChild(el('div', { class: 'sap-bulk__current', title: 'Valor actual', text: currentSummary(f) }));

        var ctl = el('div', { class: 'sap-bulk__ctl' });
        if (f.kind === 'tri') {
            var seg = el('div', { class: 'sap-bulk__seg', role: 'radiogroup', 'aria-label': f.label });
            [['keep', 'Mantener'], ['yes', 'Sí'], ['no', 'No']].forEach(function (m) {
                var b = el('button', { type: 'button', role: 'radio', 'aria-checked': s.mode === m[0] ? 'true' : 'false', class: 'sap-bulk__segbtn' + (s.mode === m[0] ? ' is-on' : '') });
                b.textContent = m[1];
                b.addEventListener('click', function () { s.mode = m[0]; rerenderRow(f); });
                seg.appendChild(b);
            });
            ctl.appendChild(seg);
        } else {
            var modeSel = el('select', { class: 'sap-bulk__mode', 'aria-label': 'Modo para ' + f.label });
            MODES[f.kind].forEach(function (m) {
                var o = el('option', { value: m[0] }); o.textContent = m[1]; if (s.mode === m[0]) o.selected = true; modeSel.appendChild(o);
            });
            modeSel.addEventListener('change', function () {
                s.mode = modeSel.value;
                if (s.mode === 'keep') { s.value = null; s.label = ''; s.values = []; s.input = ''; }
                rerenderRow(f);
            });
            ctl.appendChild(modeSel);
            if (s.mode !== 'keep') ctl.appendChild(valueControl(f, s));
        }
        row.appendChild(ctl);

        var msg = el('div', { class: 'sap-bulk__msg' });
        if (s.error) { msg.textContent = s.error; msg.classList.add('is-error'); row.classList.add('has-error'); }
        else if (f.key === 'currency' && s.mode === 'set') { msg.textContent = 'Cambiar la moneda no convierte los importes.'; msg.classList.add('is-warn'); }
        else if (f.key === 'lead_time_text' && s.mode === 'set') { msg.textContent = 'Solo se guarda en los productos «Sobre pedido».'; }
        row.appendChild(msg);
        return row;
    }

    function valueControl(f, s) {
        var wrap = el('div', { class: 'sap-bulk__value' });
        if (f.kind === 'f4' || f.kind === 'multi') {
            var shown = f.kind === 'f4' ? (s.label || '') : s.values.map(function (v) { return v.label || v.id; }).join(', ');
            var inp = el('input', { type: 'text', readonly: true, class: 'sap-bulk__f4', value: shown, placeholder: f.kind === 'multi' && s.mode === 'replace' ? 'Vacío = quitar todas' : 'Elegir con la lupa (F4)', 'aria-label': f.label });
            var btn = el('button', { type: 'button', class: 'sap-bulk__lupa', title: 'Ayuda para búsqueda (F4)', 'aria-label': 'Buscar ' + f.label });
            btn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>';
            var openF4 = function () { pick(f, s); };
            btn.addEventListener('click', openF4);
            inp.addEventListener('dblclick', openF4);
            inp.addEventListener('keydown', function (e) {
                if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); openF4(); }
                if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); s.value = null; s.label = ''; s.values = []; rerenderRow(f); }
            });
            wrap.appendChild(inp);
            wrap.appendChild(btn);
        } else if (f.kind === 'select') {
            var sel = el('select', { 'aria-label': f.label });
            var o0 = el('option', { value: '' }); o0.textContent = 'Elige…'; sel.appendChild(o0);
            f.options.forEach(function (o) { var op = el('option', { value: o[0] }); op.textContent = o[1]; if (s.value === o[0]) op.selected = true; sel.appendChild(op); });
            sel.addEventListener('change', function () { s.value = sel.value || null; rerenderRow(f); });
            wrap.appendChild(sel);
        } else if (f.kind === 'money') {
            var unit = s.mode === 'pct_up' || s.mode === 'pct_down' ? '%' : '$';
            var mi = el('input', { type: 'text', inputmode: 'decimal', class: 'sap-bulk__num', value: s.input, 'aria-label': f.label, placeholder: unit === '%' ? '0.0' : '0.00' });
            mi.addEventListener('input', function () { s.input = mi.value; validate(f); updateMsg(f); refresh(); });
            mi.addEventListener('blur', function () { rerenderRow(f, true); });
            wrap.appendChild(el('span', { class: 'sap-bulk__unit', text: unit }));
            wrap.appendChild(mi);
        } else if (f.kind === 'text' && s.mode === 'set') {
            var ti = el('input', { type: 'text', maxlength: String(f.max || 150), value: s.input, 'aria-label': f.label, placeholder: 'Ej. 2 a 3 semanas' });
            ti.addEventListener('input', function () { s.input = ti.value; validate(f); updateMsg(f); refresh(); });
            wrap.appendChild(ti);
        }
        return wrap;
    }

    function pick(f, s) {
        if (!(window.SAP && SAP.f4 && SAP.f4.open)) {
            if (f.key === 'tags') {
                var t = window.prompt('Etiquetas separadas por coma');
                if (t != null) { s.values = t.split(',').map(function (x) { return x.trim(); }).filter(Boolean).map(function (x) { return { id: x, label: x }; }); rerenderRow(f); }
            } else {
                status('La ayuda de búsqueda (F4) no está disponible.', 'bad');
            }
            return;
        }
        var multi = f.kind === 'multi';
        SAP.f4.open({
            title: f.label,
            entity: f.entity,
            multi: multi,
            allowCreate: !!f.allowCreate,
            selected: multi ? s.values.map(function (v) { return v.id; }) : (s.value != null ? [s.value] : []),
            onSelect: function (rows) {
                rows = rows || [];
                if (multi) {
                    s.values = rows.map(function (r) { return { id: r.id, label: r.label || r.name || String(r.id) }; });
                } else if (rows[0]) {
                    s.value = rows[0].id;
                    s.label = rows[0].label || rows[0].name || String(rows[0].id);
                }
                rerenderRow(f);
            },
            onClear: function () { s.value = null; s.label = ''; s.values = []; rerenderRow(f); }
        });
    }

    function rerenderRow(f, keepFocus) {
        if (!S || !S.handle) return;
        validate(f);
        var old = S.handle.el.querySelector('.sap-bulk__row[data-field="' + f.key + '"]');
        if (old) {
            var fresh = renderRow(f);
            old.parentNode.replaceChild(fresh, old);
            if (!keepFocus) {
                var target = fresh.querySelector('.sap-bulk__value input:not([readonly]), .sap-bulk__value select, .sap-bulk__f4');
                if (target && S.state[f.key].mode !== 'keep') { try { target.focus(); } catch (e) {} }
            }
        }
        refresh();
    }

    function updateMsg(f) {
        var row = S.handle.el.querySelector('.sap-bulk__row[data-field="' + f.key + '"]');
        if (!row) return;
        var msg = row.querySelector('.sap-bulk__msg');
        var s = S.state[f.key];
        msg.className = 'sap-bulk__msg' + (s.error ? ' is-error' : '');
        msg.textContent = s.error || '';
        row.classList.toggle('has-error', !!s.error);
    }

    function hasErrors() {
        return FIELDS.some(function (f) { return S.state[f.key].mode !== 'keep' && S.state[f.key].error; });
    }

    function refresh() {
        if (!S || !S.handle) return;
        var box = S.handle.el.querySelector('[data-bulk-preview]');
        var results = S.products.map(function (p) { return { p: p, r: computeProduct(p) }; });
        var changed = results.filter(function (x) { return x.r.changes.length; });
        var errors = hasErrors();
        var applyBtn = S.handle.buttons && S.handle.buttons.apply;
        if (applyBtn) {
            applyBtn.disabled = errors || !changed.length;
            applyBtn.textContent = 'Aplicar a ' + changed.length + ' producto' + (changed.length === 1 ? '' : 's');
        }

        var html = '<div class="sap-bulk__phead">Vista previa · ' + changed.length + ' de ' + S.products.length + ' productos cambian</div>';
        if (errors) html += '<div class="sap-bulk__perr">Corrige los campos marcados para aplicar.</div>';
        if (!changed.length) {
            html += '<div class="sap-bulk__pempty">Sin cambios: elige un modo distinto de «Mantener» en algún campo.</div>';
        } else {
            html += '<table class="sap-bulk__ptable"><thead><tr><th>SKU</th><th>Producto</th><th>Cambios</th><th>Margen sin IVA</th></tr></thead><tbody>';
            changed.slice(0, 60).forEach(function (x) {
                var ch = x.r.changes.map(function (c) {
                    return '<div><span class="sap-bulk__pfield">' + esc(c.label) + ':</span> <s>' + esc(c.before) + '</s> → <b>' + esc(c.after) + '</b></div>';
                }).join('');
                x.r.notes.forEach(function (n) { ch += '<div class="sap-bulk__pnote">' + esc(n) + '</div>'; });
                x.r.warn.forEach(function (n) { ch += '<div class="sap-bulk__pwarn">' + esc(n) + '</div>'; });
                html += '<tr><td class="sap-mono">' + esc(x.p.sku) + '</td><td>' + esc(x.p.name) + '</td><td>' + ch + '</td>' +
                    '<td><span class="sap-bulk__m sap-bulk__m--' + marginTone(x.r.marginBefore) + '">' + marginText(x.r.marginBefore) + '</span> → ' +
                    '<span class="sap-bulk__m sap-bulk__m--' + marginTone(x.r.marginAfter) + '">' + marginText(x.r.marginAfter) + '</span></td></tr>';
            });
            html += '</tbody></table>';
            if (changed.length > 60) html += '<div class="sap-bulk__pnote">… y ' + (changed.length - 60) + ' productos más.</div>';
        }
        box.innerHTML = html;
    }

    // ---------- guardar ----------
    function buildPayload() {
        var changes = [];
        var catOps = null;
        var st = S.state;
        S.products.forEach(function (p) {
            var r = computeProduct(p);
            Object.keys(r.after).forEach(function (key) {
                if (key === 'additional_categories') return;
                var v = r.after[key];
                var field = key;
                if (key === 'tags') v = JSON.stringify(v);
                changes.push({ id: p.id, field: field, value: v });
            });
        });
        if (st.additional_categories.mode !== 'keep' && !st.additional_categories.error) {
            catOps = {
                mode: st.additional_categories.mode,
                category_ids: st.additional_categories.values.map(function (v) { return Number(v.id); }),
                ids: S.products.map(function (p) { return p.id; })
            };
        }
        return { changes: changes, catOps: catOps };
    }

    function apply() {
        if (!S || hasErrors()) return false;
        var c = cfgEl();
        var payload = buildPayload();
        if (!payload.changes.length && !payload.catOps) return false;
        var touched = {};
        payload.changes.forEach(function (ch) { touched[ch.id] = 1; });
        var count = S.products.length;
        status('Aplicando cambios a ' + count + ' productos…', 'info');

        var step1 = payload.changes.length
            ? request(c.dataset.saveUrl, { method: 'POST', body: { changes: payload.changes } })
            : Promise.resolve({ ok: true, data: { results: [] } });

        return step1.then(function (r1) {
            if (!r1.ok) {
                status((r1.data && r1.data.message) || 'No se guardó el lote.', 'bad');
                return false;
            }
            var results = (r1.data && r1.data.results) || [];
            var failed = results.filter(function (x) { return !x.ok; });
            var step2 = payload.catOps
                ? request(c.dataset.categoriesUrl, { method: 'POST', body: payload.catOps })
                : Promise.resolve({ ok: true, data: { changed: 0 } });
            return step2.then(function (r2) {
                var okFields = results.length - failed.length;
                var catChanged = r2.ok && r2.data ? (r2.data.changed || 0) : 0;
                if (r2.ok && payload.catOps) {
                    payload.catOps.ids.forEach(function (id) { touched[id] = 1; });
                }
                var n = Object.keys(touched).length;
                var msg;
                var tone;
                if (!r2.ok) {
                    msg = 'Se guardaron ' + okFields + ' cambios, pero no las categorías adicionales: ' + ((r2.data && r2.data.message) || 'error');
                    tone = 'warn';
                } else if (failed.length) {
                    var first = failed[0];
                    var prod = S.products.filter(function (p) { return p.id === first.id; })[0];
                    msg = 'Edición en lote: ' + okFields + ' cambios guardados, ' + failed.length + ' rechazados (' + (prod ? prod.sku + ' · ' : '') + (first.error || 'error') + ').';
                    tone = 'warn';
                } else {
                    msg = 'Edición en lote aplicada a ' + n + ' producto' + (n === 1 ? '' : 's') + ' · ' + okFields + ' cambios' + (catChanged ? ' · categorías en ' + catChanged : '') + '.';
                    tone = 'ok';
                }
                var batchId = r1.data && r1.data.batch_id;
                var undoUrl = c.dataset.undoUrl;
                if (batchId && undoUrl && okFields > 0) {
                    var undo = function () { undoBatch(undoUrl, batchId); };
                    status(msg + ' Puedes deshacerlo durante 15 minutos.', tone, { actions: [{ label: 'Deshacer', onClick: undo }] });
                    if (window.SAP && SAP.toast) SAP.toast(msg, { tone: tone, timeout: 10000, action: { label: 'Deshacer', onClick: undo } });
                } else {
                    status(msg, tone);
                }
                if (window.SAP_LIST && typeof SAP_LIST.reload === 'function') SAP_LIST.reload();
                document.dispatchEvent(new CustomEvent('sap:bulk-applied', { detail: { ids: Object.keys(touched).map(Number), batch_id: r1.data && r1.data.batch_id } }));
                return true;
            });
        });
    }

    /** «Deshacer» el lote (15 min): regresa los campos que nadie cambió después. */
    function undoBatch(url, batchId) {
        request(url, { method: 'POST', body: { batch_id: batchId } }).then(function (r) {
            var msg = (r.data && r.data.message) || (r.ok ? 'Se deshizo el lote.' : 'No se pudo deshacer el lote.');
            status(msg, r.ok ? (r.data && r.data.skipped && r.data.skipped.length ? 'warn' : 'ok') : 'bad');
            if (r.ok && window.SAP_LIST && typeof SAP_LIST.reload === 'function') SAP_LIST.reload();
        });
    }

    document.addEventListener('sap:action', function (e) {
        if (e.detail && e.detail.id === 'bulk-edit') open();
    });

    window.SAP_BULK = { open: open, undo: undoBatch, _compute: function () { return S ? S.products.map(computeProduct) : []; } };
})();
