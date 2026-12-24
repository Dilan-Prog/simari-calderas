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
    // Catálogo de unidades del servidor (incluye las creadas desde la lupa).
    try { var u = JSON.parse((cfgEl() || document.createElement('i')).getAttribute('data-units') || 'null'); if (u && u.length) UNITS = u; } catch (e) {}
    var AVAIL = [['draft', 'Borrador'], ['available', 'Disponible'], ['on_order', 'Sobre pedido'], ['out_of_stock', 'Agotado'], ['discontinued', 'Descontinuado']];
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

    // ---------- UI (port literal de ProductoEditarLote.dc.html) ----------
    var MODE_LABEL = { keep: 'Mantener', set: 'Cambiar', add: 'Agregar', remove: 'Quitar', replace: 'Reemplazar', blank: 'En blanco' };
    var MONEY_LABEL = { keep: 'Mantener', set: 'Fijar', pct_up: '+%', pct_down: '−%', add: '+$' };
    var MODE_TIP = {
        keep: 'Mantener el valor actual de cada producto', set: 'Cambiar a un mismo valor', add: 'Agregar a las que ya tiene cada producto',
        remove: 'Quitar a quien las tenga', replace: 'Reemplazar por exactamente estas', blank: 'Dejarlo vacío en todos'
    };
    var MONEY_TIP = {
        keep: 'Mantener el valor actual de cada producto', set: 'Fijar el mismo importe en todos', pct_up: 'Subir un porcentaje sobre el importe de cada producto',
        pct_down: 'Bajar un porcentaje sobre el importe de cada producto', add: 'Sumar un importe fijo al de cada producto'
    };
    var NOTES = {
        'currency.set': 'No convierte importes: solo cambia la moneda en que están capturados.',
        'price.set': 'El mismo importe para todos.',
        'cost.set': 'El mismo importe para todos.',
        'price.pct': 'Se calcula sobre el precio de cada producto, a centavos.',
        'cost.pct': 'Se calcula sobre el costo de cada producto, a centavos.',
        'lead_time_text.set': 'Solo se guarda en productos «Sobre pedido»; en los demás se omite.',
        'tags.add': 'Se suman a las que ya tiene cada producto, sin duplicar aunque cambien mayúsculas.',
        'tags.remove': 'Quita estas etiquetas a quien las tenga.',
        'tags.replace': 'Deja exactamente estas etiquetas.',
        'additional_categories.add': 'Se suman sin duplicar; si alguna es la categoría principal del producto, se omite.',
        'additional_categories.remove': 'Se quitan de los productos que las tengan.',
        'additional_categories.replace': 'Reemplaza todas las adicionales por estas.',
        'supplier_id.set': 'Queda como proveedor principal de cada producto.'
    };
    var AVAIL_DOT = { draft: '#6b7280', available: '#16a34a', on_order: '#ea580c', out_of_stock: '#dc2626', discontinued: '#7c3aed' };
    var VIS_TIP = {
        is_active: 'Se puede vender y aparece en el sistema', publish_on_website: 'Visible en la tienda en línea',
        show_in_merchant_center: 'Incluir en el feed de Google', is_featured: 'Aparece en destacados de la tienda',
        is_new: 'Muestra la etiqueta «Nuevo»', is_recommended: 'Aparece en «Recomendados»', accepts_msi: 'Acepta MSI con Mercado Pago'
    };
    var SVG = function (d, size, sw) {
        return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 2) +
            '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"></path></svg>';
    };
    var I_X = 'M18 6 6 18M6 6l12 12';
    var I_LUPA = 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35';
    var I_RESET = 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8M3 3v5h5';
    var I_WARN = 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z';
    var I_INFO = 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01';

    function modesOf(f) { return f.kind === 'select' ? MODES.f4 : MODES[f.kind]; }
    function modeLabel(f, m) { return f.kind === 'money' ? MONEY_LABEL[m] : MODE_LABEL[m]; }
    function isPct(m) { return m === 'pct_up' || m === 'pct_down'; }
    function currencySuffix() {
        var cs = S.products.map(function (p) { return p.currency || 'MXN'; }).filter(function (c, i, a) { return a.indexOf(c) === i; });
        return cs.length === 1 ? cs[0] : 'c/u';
    }
    function curTip(f) { return S.products.map(function (p) { return p.sku + ': ' + displayValue(f, p, p[f.key]); }).join(' · '); }
    function noteOf(f, s) {
        if (s.mode === 'keep') return '';
        var k = f.key + '.' + (f.kind === 'money' && s.mode !== 'set' ? 'pct' : s.mode);
        return NOTES[k] || '';
    }
    function isPristine() {
        return FIELDS.every(function (f) { return S.state[f.key].mode === 'keep'; });
    }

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
        var n = S.products.length;
        var skus = S.products.map(function (p) { return p.sku; });
        var root = el('div', { class: 'sap-bulk' });
        var form = el('div', { class: 'sap-bulk__form' });
        var section = null;
        var vis = null;
        FIELDS.forEach(function (f) {
            if (f.needs === 'material_types' && !S.hasMaterialTypes) return;
            if (f.kind === 'tri') {
                if (!vis) {
                    form.appendChild(el('div', { class: 'sap-bulk__vishead' }, '<span>Visibilidad en tienda</span><span>Clic en el interruptor: Sí ↔ No · ↺ regresa a «Mantener»</span>'));
                    vis = el('div', { class: 'sap-bulk__vis' });
                    form.appendChild(vis);
                }
                vis.appendChild(renderSwitch(f));
                return;
            }
            if (f.section !== section) {
                section = f.section;
                form.appendChild(el('div', { class: 'sap-bulk__sechead', 'aria-hidden': 'true' }, '<span>' + esc(section) + '</span><span>ACCIÓN</span><span>NUEVO VALOR</span>'));
            }
            form.appendChild(renderRow(f));
        });
        root.appendChild(form);
        root.appendChild(el('div', { class: 'sap-bulk__preview', 'data-bulk-preview': '1' }));

        var buttons = [
            { id: 'cancel', label: 'Cancelar', onClick: function () { status('Edición en lote cancelada: no se cambió nada', 'info'); } },
            { id: 'apply', label: 'Aplicar a ' + n + ' productos', primary: true, disabled: true, onClick: function () { return apply(); } }
        ];
        if (window.SAP && SAP.dialog) {
            S.handle = SAP.dialog.open({
                title: 'Editar ' + n + ' productos en lote',
                content: root, buttons: buttons,
                className: 'sap-dialog--bulk', closeOnBackdrop: false,
                onClose: function () { S = null; }
            });
            dressHead(skus);
        } else {
            S.handle = fallbackDialog(root, buttons);
        }
        refresh();
    }

    /** Cabecera del diseño: título + SKUs, descripción, «Restablecer todo» y ✕; pie con el estado. */
    function dressHead(skus) {
        var h = S.handle;
        var head = h.el.querySelector('.sap-dialog__head');
        var title = h.el.querySelector('.sap-dialog__title');
        if (!head || !title) return;
        h.el.setAttribute('aria-describedby', title.id + '-d');
        var box = el('div', { class: 'sap-bulk__titles' });
        var line = el('div', { class: 'sap-bulk__titleline' });
        head.insertBefore(box, title);
        line.appendChild(title);
        line.appendChild(el('span', { class: 'sap-bulk__skus', title: S.products.map(function (p) { return p.sku + ' · ' + p.name; }).join('\n'), text: skus.join(' · ') }));
        box.appendChild(line);
        box.appendChild(el('span', { class: 'sap-bulk__desc', id: title.id + '-d', text: 'Cada campo arranca en «Mantener». Solo cambia lo que elijas · «‹ varios ›» = los productos tienen valores distintos · El SKU es automático y no se edita en lote.' }));
        var reset = el('button', { type: 'button', class: 'sap-bulk__reset', 'data-bulk-reset': '1', text: 'Restablecer todo' });
        reset.addEventListener('click', function () {
            S.state = initialState();
            var form = h.el.querySelector('.sap-bulk__form');
            FIELDS.forEach(function (f) {
                var old = form.querySelector('[data-field="' + f.key + '"]');
                if (old) old.parentNode.replaceChild(f.kind === 'tri' ? renderSwitch(f) : renderRow(f), old);
            });
            status('Todos los campos regresaron a «Mantener»', 'info');
            refresh();
        });
        var x = h.el.querySelector('.sap-dialog__x');
        head.insertBefore(reset, x);
        if (x) { x.innerHTML = SVG(I_X, 18); x.setAttribute('aria-label', 'Cerrar sin aplicar'); }
        var left = h.el.querySelector('.sap-dialog__foot-left');
        if (left) left.appendChild(el('span', { class: 'sap-bulk__foot', role: 'status', 'data-bulk-foot': '1' }));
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

    function setMode(f, m) {
        var s = S.state[f.key];
        if (s.mode === m) return;
        var prev = s.mode;
        s.mode = m;
        if (m === 'keep') { s.value = null; s.label = ''; s.values = []; s.input = ''; }
        if (f.kind === 'money' && isPct(m) !== isPct(prev)) s.input = '';
        if (f.kind === 'text' && m !== 'set') s.input = '';
        status(f.label + ': ' + modeLabel(f, m), 'info');
        rerenderRow(f);
        var needLk = ((f.kind === 'f4' || f.kind === 'select') && m === 'set' && s.value == null) ||
            (f.kind === 'multi' && m !== 'keep' && m !== 'replace' && !s.values.length);
        if (needLk) pick(f, s);
    }
    function start(f) {
        if (f.kind === 'multi') return setMode(f, 'add');
        setMode(f, 'set');
    }

    function renderRow(f) {
        var s = S.state[f.key];
        var keep = s.mode === 'keep';
        var err = !keep && s.error;
        var row = el('div', { class: 'sap-bulk__row' + (err ? ' has-error' : ''), 'data-field': f.key });
        var grid = el('div', { class: 'sap-bulk__grid' });
        var lid = 'bk-l-' + f.key;

        var lab = el('span', { id: lid, class: 'sap-bulk__label' });
        lab.appendChild(el('span', { class: 'sap-bulk__ltext', text: f.label }));
        if (!keep && !err) lab.appendChild(el('span', { class: 'sap-bulk__dot', title: 'Este campo cambia' }));
        grid.appendChild(lab);

        var seg = el('div', { class: 'sap-bulk__seg', role: 'radiogroup', 'aria-labelledby': lid });
        modesOf(f).forEach(function (m) {
            var on = s.mode === m[0];
            var b = el('button', {
                type: 'button', class: 'sap-bulk__segbtn' + (on ? ' is-on' : ''), role: 'radio', 'aria-checked': on ? 'true' : 'false',
                title: (f.kind === 'money' ? MONEY_TIP : MODE_TIP)[m[0]], 'aria-label': 'Modo para ' + f.label + ': ' + modeLabel(f, m[0])
            });
            b.textContent = modeLabel(f, m[0]);
            b.addEventListener('click', function () { setMode(f, m[0]); });
            seg.appendChild(b);
        });
        grid.appendChild(seg);

        var val = el('div', { class: 'sap-bulk__val' });
        val.appendChild(valueControl(f, s, lid));
        grid.appendChild(val);
        row.appendChild(grid);

        var msg = err || noteOf(f, s);
        if (msg) row.appendChild(el('div', { class: 'sap-bulk__msg' + (err ? ' is-error' : ''), role: err ? 'alert' : 'note', text: msg }));
        return row;
    }

    function lupaBtn(f, s) {
        var b = el('button', { type: 'button', class: 'sap-bulk__lupa', 'aria-label': 'Buscar ' + f.label.toLowerCase() + ' (F4)', title: 'Buscar ' + f.label.toLowerCase() + ' (F4)' });
        b.innerHTML = SVG(I_LUPA, 14);
        b.addEventListener('click', function () { if (s.mode === 'keep') start(f); else pick(f, s); });
        return b;
    }
    function keyHandler(f, s) {
        return function (e) {
            if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown') || e.key === 'Enter') {
                e.preventDefault();
                if (s.mode === 'keep') start(f); else pick(f, s);
            } else if ((e.key === 'Delete' || e.key === 'Backspace') && s.mode !== 'keep') {
                e.preventDefault(); setMode(f, 'keep');
            }
        };
    }

    function valueControl(f, s, lid) {
        var wrap = el('span', { class: 'sap-bulk__fld' });
        var lk = f.kind === 'f4' || f.kind === 'select' || f.kind === 'multi';
        if (s.mode === 'keep') {
            var ro = el('input', { type: 'text', readonly: true, class: 'sap-bulk__keep' + (lk ? ' has-lupa' : ''), value: 'Actual: ' + currentSummary(f), title: curTip(f), 'aria-labelledby': lid });
            ro.addEventListener('click', function () { if (!lk) start(f); });
            ro.addEventListener('dblclick', function () { start(f); });
            ro.addEventListener('keydown', keyHandler(f, s));
            wrap.appendChild(ro);
            if (lk) wrap.appendChild(lupaBtn(f, s));
            return wrap;
        }
        if (f.kind === 'f4' || f.kind === 'select') {
            var shown = f.kind === 'f4' ? (s.label || '') : (s.value ? labelOf(f.options, s.value) : '');
            var dot = f.key === 'availability' && s.value ? AVAIL_DOT[s.value] : null;
            var inp = el('input', {
                type: 'text', readonly: true, class: 'sap-bulk__in sap-bulk__in--lk' + (dot ? ' has-dot' : ''), value: shown, placeholder: 'Elige con F4…',
                title: 'Doble clic o F4 para buscar · Supr regresa a «Mantener»', 'aria-labelledby': lid, 'aria-haspopup': 'dialog', 'aria-invalid': s.error ? 'true' : 'false'
            });
            inp.addEventListener('dblclick', function () { pick(f, s); });
            inp.addEventListener('keydown', keyHandler(f, s));
            wrap.appendChild(inp);
            if (dot) { var d = el('span', { class: 'sap-bulk__adot', 'aria-hidden': 'true' }); d.style.background = dot; wrap.appendChild(d); }
            wrap.appendChild(lupaBtn(f, s));
        } else if (f.kind === 'multi') {
            var box = el('div', {
                class: 'sap-bulk__chips sap-bulk__in--lk', tabindex: '0', role: 'button', 'aria-labelledby': lid, 'aria-haspopup': 'dialog',
                'aria-invalid': s.error ? 'true' : 'false', title: 'F4, doble clic o lupa para elegir · × quita'
            });
            var tone = s.mode === 'add' ? 'add' : (s.mode === 'remove' ? 'remove' : 'replace');
            var sign = s.mode === 'add' ? '+' : (s.mode === 'remove' ? '−' : '');
            s.values.forEach(function (v) {
                var t = String(v.label || v.id);
                var chip = el('span', { class: 'sap-bulk__chip sap-bulk__chip--' + tone, title: modeLabel(f, s.mode) + ': ' + t });
                chip.innerHTML = '<span aria-hidden="true">' + sign + '</span><span class="sap-bulk__chipt">' + esc(t) + '</span>';
                var rm = el('button', { type: 'button', class: 'sap-bulk__chipx', 'aria-label': 'Quitar «' + t + '» de la lista', title: 'Quitar «' + t + '» de la lista' });
                rm.innerHTML = SVG(I_X, 10);
                rm.addEventListener('click', function (e) {
                    e.stopPropagation();
                    s.values = s.values.filter(function (x) { return x !== v; });
                    rerenderRow(f);
                });
                chip.appendChild(rm);
                box.appendChild(chip);
            });
            if (!s.values.length) box.appendChild(el('span', { class: 'sap-bulk__ph', text: s.mode === 'replace' ? 'Ninguna: se quitarán todas' : 'F4 o lupa para elegir…' }));
            box.addEventListener('dblclick', function () { pick(f, s); });
            box.addEventListener('keydown', keyHandler(f, s));
            wrap.className += ' is-block';
            wrap.appendChild(box);
            wrap.appendChild(lupaBtn(f, s));
        } else if (f.kind === 'money') {
            var pct = isPct(s.mode);
            var line = el('span', { class: 'sap-bulk__numline' });
            var nb = el('span', { class: 'sap-bulk__numbox' + (pct ? ' is-pct' : '') });
            var pre = s.mode === 'set' || s.mode === 'add';
            if (pre) nb.appendChild(el('span', { class: 'sap-bulk__pre', 'aria-hidden': 'true', text: '$' }));
            var suf = pct ? '%' : currencySuffix();
            var mi = el('input', {
                type: 'text', inputmode: 'decimal', class: 'sap-bulk__in sap-bulk__num' + (pre ? ' has-pre' : '') + (suf === 'c/u' ? ' suf-cu' : ''), value: s.input,
                'aria-labelledby': lid, 'aria-invalid': s.error ? 'true' : 'false', placeholder: pct ? '5' : '0.00'
            });
            mi.addEventListener('input', function () { s.input = mi.value; validate(f); updateMsg(f); refresh(); });
            mi.addEventListener('blur', function () {
                if (!pct && s.input !== '' && !isNaN(parseNum(s.input))) s.input = parseNum(s.input).toFixed(2);
                rerenderRow(f, true);
            });
            nb.appendChild(mi);
            nb.appendChild(el('span', { class: 'sap-bulk__suf', 'aria-hidden': 'true', text: suf }));
            line.appendChild(nb);
            line.appendChild(el('span', { class: 'sap-bulk__sample', 'data-sample': f.key }));
            wrap.appendChild(line);
        } else if (f.kind === 'text' && s.mode === 'set') {
            var ti = el('input', {
                type: 'text', maxlength: String(f.max || 150), value: s.input, class: 'sap-bulk__in sap-bulk__text', 'aria-labelledby': lid,
                'aria-invalid': s.error ? 'true' : 'false', placeholder: 'Ej.: 3 a 4 semanas'
            });
            var cnt = el('span', { class: 'sap-bulk__cnt', 'aria-hidden': 'true', text: s.input.length + '/' + (f.max || 150) });
            ti.addEventListener('input', function () { s.input = ti.value; cnt.textContent = ti.value.length + '/' + (f.max || 150); validate(f); updateMsg(f); refresh(); });
            wrap.appendChild(ti);
            wrap.appendChild(cnt);
        } else if (f.kind === 'text' && s.mode === 'blank') {
            wrap.appendChild(el('span', { class: 'sap-bulk__blank', text: 'Se borra en los ' + S.products.length + ' productos' }));
        }
        return wrap;
    }

    /** Interruptor con estado «Mantener» (perilla al centro). */
    function renderSwitch(f) {
        var s = S.state[f.key];
        var changed = s.mode !== 'keep';
        var v = s.mode === 'yes';
        var n = S.products.length;
        var yes = S.products.filter(function (p) { return !!p[f.key]; }).length;
        var curTxt = yes === n ? 'Sí en todos' : (yes === 0 ? 'No en todos' : 'Sí en ' + yes + ' de ' + n);
        var card = el('div', { class: 'sap-bulk__sw' + (changed ? ' is-changed' : ''), 'data-field': f.key, title: f.label + ' · ' + (VIS_TIP[f.key] || '') + ' (' + f.key + ')' });
        var lid = 'bk-v-' + f.key;
        card.appendChild(el('span', { class: 'sap-bulk__swtext' },
            '<span id="' + lid + '" class="sap-bulk__swl">' + esc(f.label) + '</span>' +
            '<span class="sap-bulk__swd">' + esc(changed ? 'Cambia a ' + (v ? 'Sí' : 'No') + ' · hoy: ' + curTxt.toLowerCase() : 'Mantener · ' + curTxt) + '</span>'));
        if (changed) {
            var r = el('button', { type: 'button', class: 'sap-bulk__swreset', 'aria-label': 'Regresar «' + f.label + '» a Mantener', title: 'Regresar «' + f.label + '» a Mantener' });
            r.innerHTML = SVG(I_RESET, 13);
            r.addEventListener('click', function () { s.mode = 'keep'; status(f.label + ': Mantener', 'info'); swap(); });
            card.appendChild(r);
        }
        var sw = el('button', {
            type: 'button', role: 'switch', class: 'sap-bulk__switch' + (changed ? (v ? ' is-yes' : ' is-no') : ''),
            'aria-checked': changed ? (v ? 'true' : 'false') : 'mixed', 'aria-labelledby': lid
        });
        sw.innerHTML = '<span>' + (changed ? '' : '–') + '</span>';
        sw.addEventListener('click', function () {
            var nv = changed ? !v : yes !== n;
            s.mode = nv ? 'yes' : 'no';
            status(f.label + ': ' + (nv ? 'Sí' : 'No') + ' en los ' + n + ' productos', 'info');
            swap();
        });
        card.appendChild(sw);
        function swap() {
            var fresh = renderSwitch(f);
            if (card.parentNode) card.parentNode.replaceChild(fresh, card);
            var b = fresh.querySelector('.sap-bulk__switch'); if (b) b.focus();
            refresh();
        }
        return card;
    }

    /** Lupa local para listas fijas (moneda, unidad, disponibilidad). */
    function pickLocal(f, s) {
        var h = null;
        var list = el('div', { class: 'sap-bulk__lklist', role: 'listbox', 'aria-label': f.label });
        f.options.forEach(function (o, i) {
            var on = s.value === o[0];
            var b = el('button', { type: 'button', role: 'option', class: 'sap-bulk__lkopt' + (on ? ' is-on' : ''), 'aria-selected': on ? 'true' : 'false' });
            b.innerHTML = (f.key === 'availability' ? '<span class="sap-bulk__adot is-inline" style="background:' + AVAIL_DOT[o[0]] + '"></span>' : '') +
                '<b>' + esc(o[1]) + '</b><span class="sap-mono">' + esc(o[0]) + '</span>';
            if ((s.value == null && i === 0) || on) b.setAttribute('autofocus', '');
            b.addEventListener('click', function () { s.value = o[0]; s.label = o[1]; if (h) h.close(); rerenderRow(f); });
            list.appendChild(b);
        });
        list.addEventListener('keydown', function (e) {
            var items = Array.prototype.slice.call(list.querySelectorAll('.sap-bulk__lkopt'));
            var i = items.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') { e.preventDefault(); (items[i + 1] || items[0]).focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); (items[i - 1] || items[items.length - 1]).focus(); }
        });
        h = SAP.dialog.open({ title: 'Seleccionar ' + f.label.toLowerCase(), hint: '↑ ↓ mover · Enter o clic elige · Esc cierra', content: list, layer: 'f4', width: 420, className: 'sap-dialog--bulk-lk' });
    }

    function pick(f, s) {
        if (f.kind === 'select') {
            if (window.SAP && SAP.dialog) pickLocal(f, s);
            return;
        }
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
            title: 'Seleccionar ' + f.label.toLowerCase() + (multi ? ' · ' + modeLabel(f, s.mode) : ''),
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
                var target = fresh.querySelector('.sap-bulk__val input:not([readonly]), .sap-bulk__in--lk, .sap-bulk__keep');
                if (target) { try { target.focus(); } catch (e) {} }
            }
        }
        refresh();
    }

    function updateMsg(f) {
        var row = S.handle.el.querySelector('.sap-bulk__row[data-field="' + f.key + '"]');
        if (!row) return;
        var s = S.state[f.key];
        var msg = row.querySelector('.sap-bulk__msg');
        var text = s.error || noteOf(f, s);
        if (!msg && text) { msg = el('div', { class: 'sap-bulk__msg' }); row.appendChild(msg); }
        if (msg) {
            msg.className = 'sap-bulk__msg' + (s.error ? ' is-error' : '');
            msg.setAttribute('role', s.error ? 'alert' : 'note');
            msg.textContent = text;
            msg.hidden = !text;
        }
        row.classList.toggle('has-error', !!s.error);
        var dot = row.querySelector('.sap-bulk__dot');
        if (s.error && dot) dot.parentNode.removeChild(dot);
        if (!s.error && !dot && s.mode !== 'keep') row.querySelector('.sap-bulk__label').appendChild(el('span', { class: 'sap-bulk__dot', title: 'Este campo cambia' }));
        Array.prototype.forEach.call(row.querySelectorAll('.sap-bulk__in'), function (i) { i.setAttribute('aria-invalid', s.error ? 'true' : 'false'); });
    }

    function hasErrors() {
        return FIELDS.some(function (f) { return S.state[f.key].mode !== 'keep' && S.state[f.key].error; });
    }

    function pwarn(tone, h, t) {
        return '<div class="sap-bulk__pwarn sap-bulk__pwarn--' + tone + '">' + SVG(tone === 'info' ? I_INFO : I_WARN, 13) +
            '<span>' + (h ? '<b>' + esc(h) + '</b> ' : '') + esc(t) + '</span></div>';
    }

    function refresh() {
        if (!S || !S.handle) return;
        var box = S.handle.el.querySelector('[data-bulk-preview]');
        var results = S.products.map(function (p) { return { p: p, r: computeProduct(p) }; });
        var totalCh = results.reduce(function (a, x) { return a + x.r.changes.length; }, 0);
        var changedN = results.filter(function (x) { return x.r.changes.length; }).length;
        var nWarn = results.reduce(function (a, x) { return a + x.r.notes.length + x.r.warn.length; }, 0);
        var errN = FIELDS.filter(function (f) { return S.state[f.key].mode !== 'keep' && S.state[f.key].error; }).length;
        var n = S.products.length;

        var applyBtn = S.handle.buttons && S.handle.buttons.apply;
        if (applyBtn) {
            applyBtn.disabled = errN > 0 || !totalCh;
            applyBtn.textContent = 'Aplicar a ' + n + ' productos';
            applyBtn.className = 'sap-btn sap-bulk__apply';
        }
        var reset = S.handle.el.querySelector('[data-bulk-reset]');
        if (reset) reset.disabled = isPristine();
        var foot = S.handle.el.querySelector('[data-bulk-foot]');
        if (foot) {
            foot.textContent = errN ? 'Corrige ' + errN + (errN === 1 ? ' campo' : ' campos') + ' para poder aplicar.'
                : (totalCh ? 'Se aplicará a ' + n + ' productos' + (nWarn ? ' · ' + nWarn + (nWarn === 1 ? ' aviso' : ' avisos') + ' en la vista previa' : '') + '.'
                    : 'Todo está en «Mantener»: elige al menos un cambio.');
            foot.classList.toggle('is-error', errN > 0);
        }

        // Ejemplo junto al importe: «SKU: $antes → $después» del primer producto.
        ['price', 'cost'].forEach(function (k) {
            var sm = S.handle.el.querySelector('[data-sample="' + k + '"]');
            if (!sm) return;
            var s = S.state[k];
            if (s.mode === 'keep' || s.error) { sm.textContent = ''; sm.title = ''; return; }
            var after = function (x) { return money(x.r.after.hasOwnProperty(k) ? x.r.after[k] : x.p[k]); };
            sm.textContent = results[0].p.sku + ': ' + money(results[0].p[k]) + ' → ' + after(results[0]);
            sm.title = results.map(function (x) { return x.p.sku + ': ' + money(x.p[k]) + ' → ' + after(x); }).join(' · ');
        });

        var html = '<div class="sap-bulk__phead"><span>Vista previa por producto</span><span>' +
            (totalCh ? totalCh + ' valores en ' + changedN + ' de ' + n + ' productos' : 'Sin cambios todavía') + '</span></div>';
        results.slice(0, 80).forEach(function (x) {
            var cnt = x.r.changes.length;
            var rows = x.r.changes.map(function (c) {
                return '<div role="row" class="sap-bulk__prow"><span role="cell" class="sap-bulk__pf">' + esc(c.label) + '</span>' +
                    '<span role="cell" class="sap-bulk__pa">' + esc(c.before) + '</span><span role="cell" aria-label="cambia a" class="sap-bulk__parr">→</span>' +
                    '<span role="cell" class="sap-bulk__pb">' + esc(c.after) + '</span></div>';
            });
            if (x.r.after.hasOwnProperty('price') || x.r.after.hasOwnProperty('cost')) {
                var at = 0;
                x.r.changes.forEach(function (c, i) { if (c.key === 'price' || c.key === 'cost') at = i + 1; });
                var price = x.r.after.hasOwnProperty('price') ? x.r.after.price : x.p.price;
                var cost = x.r.after.hasOwnProperty('cost') ? x.r.after.cost : x.p.cost;
                rows.splice(at, 0, '<div role="row" class="sap-bulk__prow is-margin"><span role="cell" class="sap-bulk__pf">Margen (sin IVA)</span>' +
                    '<span role="cell" class="sap-bulk__pa">' + marginText(x.r.marginBefore) + '</span><span role="cell" aria-label="cambia a" class="sap-bulk__parr">→</span>' +
                    '<span role="cell" class="sap-bulk__pb' + (price != null && cost != null && Number(price) < Number(cost) ? ' is-bad' : '') + '">' + marginText(x.r.marginAfter) + '</span></div>');
            }
            var warns = x.r.warn.map(function () { return pwarn('bad', 'Precio debajo del costo:', 'vendería con pérdida.'); })
                .concat(x.r.notes.map(function (w) {
                    var i = w.indexOf(':');
                    return pwarn(/moneda/i.test(w) ? 'warn' : 'info', i > 0 ? w.slice(0, i + 1) : '', i > 0 ? w.slice(i + 1).trim() : w);
                }));
            html += '<section class="sap-bulk__pcard"><div class="sap-bulk__pcardh"><span class="sap-bulk__pname"><span>' + esc(x.p.name) + '</span><span class="sap-bulk__psku">' + esc(x.p.sku) + '</span></span>' +
                '<span class="sap-bulk__pcount' + (cnt ? ' is-on' : '') + '">' + (cnt ? cnt + (cnt === 1 ? ' cambio' : ' cambios') : 'Sin cambios') + '</span></div>' +
                (rows.length ? '<div role="table" aria-label="Cambios de ' + esc(x.p.name) + '" class="sap-bulk__ptable">' + rows.join('') + '</div>' : '') +
                warns.join('') + '</section>';
        });
        if (results.length > 80) html += '<p class="sap-bulk__pfoot">… y ' + (results.length - 80) + ' productos más.</p>';
        html += '<p class="sap-bulk__pfoot">Al aplicar se guarda campo por campo: si un cambio no pasa la validación, los demás sí se guardan y queda en el historial de cada producto como «Edición en lote». Puedes deshacer el lote durante 15 minutos.</p>';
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
