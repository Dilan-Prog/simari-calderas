/*
 * Documento de inventario · Crear / Editar (Logistica-inventory.dc.html, aprobado 16 dic 2026).
 *  - Hoja «Agregar Inventario»: 17 filas por defecto; SKU escrito o con lupa (F4 / doble clic / Alt+↓); si el SKU
 *    coincide con el catálogo se llena la descripción, si no la fila es alta de producto NUEVO (se escribe la descripción).
 *  - Conciliar inventario: hoja de reconteo con los mal contados (contado ≠ teórico del almacén elegido).
 *  - Almacén: «+ Nuevo almacén» y «✎ Editar almacén» (endpoints de InventoryController).
 *  - Barra: Guardar (items_json), Contabilizar diferencias y Eliminar (con confirmación).
 */
(function () {
    'use strict';
    var C = window.IVD_CONFIG || {};
    var SAP = window.SAP || {};
    var RO = !!C.readonly;
    var DEFAULT_ROWS = 17;

    var bySku = {};
    (C.products || []).forEach(function (p) { bySku[String(p.sku).toUpperCase()] = p; });
    var byId = {};
    (C.products || []).forEach(function (p) { byId[p.id] = p; });

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(msg, tone) { if (SAP.status) SAP.status(msg, tone || 'info', { timeout: 6000 }); }
    function dirty() { if (SAP.dirty) SAP.dirty.set(true); }
    function num(v) { var n = parseInt(v, 10); return isNaN(n) ? null : n; }

    // ---------- Modelo de filas ----------
    var rows = (C.items || []).map(function (r) {
        var p = r.product_id ? byId[r.product_id] : bySku[String(r.sku || '').toUpperCase()];
        return { sku: r.sku || '', product_id: p ? p.id : null, description: p ? p.name : (r.description || ''), lot: r.lot || '',
            counted_qty: r.counted_qty == null ? '' : String(r.counted_qty), recount_qty: r.recount_qty == null ? '' : String(r.recount_qty),
            book_qty: r.book_qty == null ? null : r.book_qty };
    });
    while (rows.length < DEFAULT_ROWS) rows.push(blank());
    function blank() { return { sku: '', product_id: null, description: '', lot: '', counted_qty: '', recount_qty: '', book_qty: null }; }

    function setSku(row, text) {
        var t = String(text || '').trim().toUpperCase();
        var p = bySku[t];
        row.sku = t;
        if (p) { row.product_id = p.id; row.description = p.name; row.sku = p.sku; }
        else { if (row.product_id) row.description = ''; row.product_id = null; }
        row.book_qty = null;
    }
    function whId() { var s = document.getElementById('fld-warehouse_id'); return s ? s.value : ''; }
    function theo(row) {
        if (!row.product_id) return 0;
        if (row.book_qty != null) return row.book_qty;
        var st = (C.stocks || {})[row.product_id] || {};
        return st[whId()] || 0;
    }
    function filled() { return rows.filter(function (r) { return r.sku; }); }

    // ---------- Lupa de SKU (SAP.f4.open con lista fija) ----------
    function skuHelp(cur, onPick) {
        if (!SAP.f4 || !SAP.f4.open) return;
        SAP.f4.open({
            title: 'Seleccionar SKU',
            data: {
                columns: [{ key: 'sku', label: 'SKU', width: '180px' }, { key: 'label', label: 'Descripción' }],
                rows: (C.products || []).map(function (p) { return { id: String(p.id), value: p.sku, sku: p.sku, label: p.name }; }),
                meta: { noun: ['producto', 'productos'], placeholder: 'Buscar por SKU o descripción…' }
            },
            selected: cur && bySku[String(cur).toUpperCase()] ? [String(bySku[String(cur).toUpperCase()].id)] : [],
            onSelect: function (sel) { var r = sel && sel[0]; if (r) onPick(byId[r.id] || byId[parseInt(r.id, 10)]); }
        });
    }
    function lupaBtn(attr) {
        return '<button type="button" class="ivd-lupa" ' + attr + ' tabindex="-1" aria-label="Buscar SKU (F4)" title="Buscar SKU (F4)">' +
            '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14ZM20 20l-3.5-3.5"></path></svg></button>';
    }

    // ---------- Hoja de posiciones ----------
    var gridPos = document.querySelector('[data-ivd-grid="pos"] tbody');
    function paintPos() {
        if (!gridPos) return;
        var ro = RO ? ' readonly' : '';
        gridPos.innerHTML = rows.map(function (r, i) {
            var isNew = r.sku && !r.product_id;
            var desc = isNew
                ? '<td class="ivd-newcell"><span class="ivd-new" title="Este SKU no existe: queda como alta de producto nuevo">NUEVO</span><input class="is-desc" data-f="description" data-i="' + i + '" value="' + esc(r.description) + '" placeholder="Descripción del producto nuevo" aria-label="Descripción del producto nuevo, fila ' + (i + 1) + '"' + ro + '></td>'
                : '<td class="ivd-txt" title="' + esc(r.description) + '">' + esc(r.description) + '</td>';
            return '<tr>' +
                '<td class="ivd-n">' + (i + 1) + '</td>' +
                '<td class="ivd-sku' + (isNew ? ' is-new' : '') + '"><input data-f="sku" data-i="' + i + '" value="' + esc(r.sku) + '" aria-label="SKU de la fila ' + (i + 1) + '" title="Escribe el SKU, o doble clic / F4 / lupa para buscarlo"' + ro + '>' + (RO ? '' : lupaBtn('data-ivd-f4="' + i + '"')) + '</td>' +
                desc +
                '<td><input data-f="lot" data-i="' + i + '" value="' + esc(r.lot) + '" aria-label="Lote de la fila ' + (i + 1) + '"' + ro + '></td>' +
                '<td style="width:110px"><input class="is-num" inputmode="numeric" data-f="counted_qty" data-i="' + i + '" value="' + esc(r.counted_qty) + '" aria-label="Cantidad de la fila ' + (i + 1) + '"' + ro + '></td>' +
                '<td class="ivd-x">' + (RO ? '' : '<button type="button" class="ivd-del" data-ivd-del="' + i + '" aria-label="Quitar fila ' + (i + 1) + '" title="Quitar fila">×</button>') + '</td>' +
                '</tr>';
        }).join('');
        sumPos();
        paintRec();
    }
    function sumPos() {
        var f = filled(), cat = f.filter(function (r) { return r.product_id; }).length, nuevos = f.length - cat;
        var pzs = f.reduce(function (a, r) { return a + (num(r.counted_qty) || 0); }, 0);
        var el = document.querySelector('[data-ivd-sum="pos"]');
        if (el) el.textContent = cat + ' posición(es) del catálogo' + (nuevos ? ' · ' + nuevos + ' producto(s) nuevo(s)' : '') + ' · ' + pzs + ' pieza(s)';
        var np = document.querySelector('[data-ivd-npos]');
        if (np) np.textContent = String(f.length);
    }

    if (gridPos) {
        gridPos.addEventListener('input', function (e) {
            var t = e.target, i = num(t.getAttribute('data-i')), f = t.getAttribute('data-f');
            if (i == null || !f || !rows[i]) return;
            if (f === 'counted_qty') { t.value = t.value.replace(/[^\d]/g, ''); rows[i].counted_qty = t.value; sumPos(); paintRec(); }
            else if (f === 'sku') { rows[i].sku = t.value.toUpperCase(); }
            else rows[i][f] = t.value;
            dirty();
        });
        gridPos.addEventListener('change', function (e) {
            var t = e.target, i = num(t.getAttribute('data-i'));
            if (t.getAttribute('data-f') !== 'sku' || i == null) return;
            setSku(rows[i], t.value);
            paintPos();
            var p = rows[i].product_id ? byId[rows[i].product_id] : null;
            status(p ? 'Fila ' + (i + 1) + ': ' + p.sku + ' · ' + p.name : (rows[i].sku ? 'Fila ' + (i + 1) + ': SKU «' + rows[i].sku + '» no existe · queda como alta de producto nuevo' : ''), p ? 'info' : 'warn');
        });
        gridPos.addEventListener('keydown', function (e) {
            var t = e.target;
            if (t.getAttribute('data-f') !== 'sku' || RO) return;
            if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); openRowHelp(num(t.getAttribute('data-i'))); }
        });
        gridPos.addEventListener('dblclick', function (e) {
            var t = e.target;
            if (t.getAttribute('data-f') === 'sku' && !RO) openRowHelp(num(t.getAttribute('data-i')));
        });
        gridPos.addEventListener('click', function (e) {
            var b = e.target.closest('[data-ivd-f4]');
            if (b) { openRowHelp(num(b.getAttribute('data-ivd-f4'))); return; }
            var d = e.target.closest('[data-ivd-del]');
            if (d) { rows.splice(num(d.getAttribute('data-ivd-del')), 1); if (!rows.length) rows.push(blank()); paintPos(); dirty(); }
        });
    }
    function openRowHelp(i) {
        if (i == null || !rows[i]) return;
        skuHelp(rows[i].sku, function (p) {
            if (!p) return;
            setSku(rows[i], p.sku);
            paintPos(); dirty();
            var inp = gridPos.querySelector('input[data-f="lot"][data-i="' + i + '"]');
            if (inp) inp.focus();
        });
    }
    var addBtn = document.querySelector('[data-ivd-add="pos"]');
    if (addBtn) addBtn.addEventListener('click', function () { rows.push(blank()); paintPos(); dirty(); var l = gridPos.querySelectorAll('input[data-f="sku"]'); if (l.length) l[l.length - 1].focus(); });

    // ---------- Conciliar inventario: hoja de reconteo ----------
    var gridRec = document.querySelector('[data-ivd-grid="rec"] tbody');
    function paintRec() {
        if (!gridRec) return;
        var list = [];
        rows.forEach(function (r, i) {
            if (!r.sku || r.counted_qty === '') return;
            var d = num(r.counted_qty) - theo(r);
            if (d !== 0 || r.recount_qty !== '') list.push(i);
        });
        var ro = RO ? ' readonly' : '';
        gridRec.innerHTML = list.length ? list.map(function (i, k) {
            var r = rows[i], t = theo(r), fin = r.recount_qty !== '' ? num(r.recount_qty) : num(r.counted_qty), d = fin - t;
            var col = d === 0 ? '#15803d' : (d > 0 ? '#a16207' : '#b91c1c');
            return '<tr><td class="ivd-n">' + (k + 1) + '</td>' +
                '<td class="ivd-txt"><b class="pyf-mono">' + esc(r.sku) + '</b>' + (r.product_id ? '' : '<span class="ivd-new">NUEVO</span>') + '</td>' +
                '<td class="ivd-txt">' + esc(r.description) + '</td><td class="ivd-txt pyf-mono">' + esc(r.lot || '—') + '</td>' +
                '<td class="ivd-txt is-r">' + t + '</td><td class="ivd-txt is-r">' + esc(r.counted_qty) + '</td>' +
                '<td style="width:110px"><input class="is-num" inputmode="numeric" data-rec="' + i + '" value="' + esc(r.recount_qty) + '" aria-label="Reconteo de ' + esc(r.sku) + '"' + ro + '></td>' +
                '<td class="ivd-txt is-r" style="color:' + col + ';font-weight:700">' + (d > 0 ? '+' : '') + d + (d === 0 ? ' · cuadra' : '') + '</td></tr>';
        }).join('') : '<tr><td colspan="8" class="ivd-txt" style="text-align:center;color:#6b7280;height:40px">Sin productos mal contados: todo lo contado cuadra con el sistema.</td></tr>';
        var s = document.querySelector('[data-ivd-sum="rec"]');
        if (s) s.textContent = list.length + ' producto(s) mal contado(s)';
    }
    if (gridRec) gridRec.addEventListener('input', function (e) {
        var t = e.target, i = num(t.getAttribute('data-rec'));
        if (i == null || !rows[i]) return;
        t.value = t.value.replace(/[^\d]/g, '');
        rows[i].recount_qty = t.value;
        dirty();
        var tr = t.closest('tr'), r = rows[i], fin = t.value !== '' ? num(t.value) : num(r.counted_qty), d = fin - theo(r);
        var cell = tr && tr.lastElementChild;
        if (cell) { cell.textContent = (d > 0 ? '+' : '') + d + (d === 0 ? ' · cuadra' : ''); cell.style.color = d === 0 ? '#15803d' : (d > 0 ? '#a16207' : '#b91c1c'); }
    });
    var whSel = document.getElementById('fld-warehouse_id');
    if (whSel) whSel.addEventListener('change', function () { rows.forEach(function (r) { r.book_qty = null; }); paintRec(); });

    // ---------- Almacén: alta y edición desde la lupa ----------
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ivd-wh]');
        if (!b || !whSel) return;
        var isEdit = b.getAttribute('data-ivd-wh') === 'edit';
        var opt = whSel.options[whSel.selectedIndex];
        if (isEdit && (!opt || !opt.value)) { status('Elige primero el almacén que quieres editar', 'warn'); return; }
        var cur = isEdit ? (opt.getAttribute('data-name') || '') : '';
        var wrap = document.createElement('div');
        wrap.innerHTML = '<label class="sap-label" for="ivdWhName">Nombre del almacén</label>' +
            '<input id="ivdWhName" class="sap-input" maxlength="100" autocomplete="off" placeholder="Ej. Bodega Querétaro" value="' + esc(cur) + '">' +
            '<p style="font-size:11.5px;color:#6b7280;margin:6px 0 0">' + (isEdit ? 'La clave ' + esc(opt.textContent.split(' · ')[0]) + ' se conserva.' : 'Se crea con la siguiente clave y queda seleccionado.') + '</p>';
        var h = SAP.dialog.open({
            title: isEdit ? 'Editar almacén' : 'Dar de alta almacén', content: wrap, layer: 'confirm',
            buttons: [
                { id: 'cancel', label: 'Cancelar' },
                { id: 'ok', label: isEdit ? 'Guardar cambios' : 'Guardar y elegir', primary: true, onClick: function () { saveWh(); return false; } }
            ]
        });
        var inp = wrap.querySelector('input');
        setTimeout(function () { inp.focus(); inp.select(); }, 30);
        inp.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); saveWh(); } });
        function saveWh() {
            var name = inp.value.trim();
            if (!name) { inp.focus(); return; }
            var url = isEdit ? C.urls.whUpdate.replace('__ID__', opt.value) : C.urls.whStore;
            SAP.fetchJson(url, { method: isEdit ? 'PUT' : 'POST', body: { name: name, is_active: true } }).then(function (r) {
                if (!r.ok) {
                    var m = (r.data && (r.data.errors && r.data.errors.name ? r.data.errors.name[0] : r.data.message)) || 'No se pudo guardar el almacén';
                    status(m, 'bad'); return;
                }
                if (isEdit) {
                    opt.setAttribute('data-name', name);
                    opt.textContent = opt.textContent.split(' · ')[0] + ' · ' + name;
                    status('Almacén ' + opt.textContent.split(' · ')[0] + ' actualizado: «' + name + '»', 'ok');
                } else {
                    var w = r.data.row || r.data.warehouse || {};
                    var o = document.createElement('option');
                    o.value = String(w.id); o.setAttribute('data-name', w.name || name);
                    o.textContent = (w.code || String(w.id).padStart(2, '0')) + ' · ' + (w.name || name);
                    whSel.appendChild(o);
                    whSel.value = String(w.id);
                    whSel.dispatchEvent(new Event('change', { bubbles: true }));
                    status('Almacén «' + name + '» dado de alta y seleccionado', 'ok');
                }
                if (whSel.__sapF4) whSel.__sapF4.refresh();
                dirty();
                if (h && h.close) h.close();
            });
        }
    });

    // ---------- Kárdex: lupa del buscador ----------
    var kxBtn = document.querySelector('[data-ivd-kx-f4]');
    var kxIn = document.getElementById('ivdKx');
    function kxHelp() { skuHelp(kxIn.value, function (p) { if (!p) return; kxIn.value = p.sku; document.getElementById('ivdKxForm').submit(); }); }
    if (kxBtn && kxIn) {
        kxBtn.addEventListener('click', kxHelp);
        kxIn.addEventListener('dblclick', kxHelp);
        kxIn.addEventListener('keydown', function (e) { if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown')) { e.preventDefault(); kxHelp(); } });
        kxIn.addEventListener('input', function () { kxIn.value = kxIn.value.toUpperCase(); });
    }

    // ---------- Guardar / Contabilizar / Eliminar ----------
    var form = document.getElementById('ivdForm');
    function serialize() {
        document.getElementById('ivdItems').value = JSON.stringify(filled().map(function (r) {
            return { sku: r.sku, product_id: r.product_id, description: r.description, lot: r.lot, counted_qty: r.counted_qty, recount_qty: r.recount_qty };
        }));
    }
    function save() {
        if (RO || !form) return false;
        var missing = filled().filter(function (r) { return !r.product_id && !String(r.description).trim(); });
        if (missing.length) { status('Escribe la descripción de ' + missing.length + ' producto(s) nuevo(s) (pestaña Agregar Inventario)', 'bad'); if (SAP.tabs && SAP.tabs.show) SAP.tabs.show('posiciones'); return false; }
        serialize();
        if (SAP.dirty) SAP.dirty.set(false);
        form.submit();
        return true;
    }
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(save);
    if (form) form.addEventListener('input', dirty);
    if (form) form.addEventListener('change', dirty);

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        if (id === 'save') { e.preventDefault(); save(); }
        else if (id === 'post') {
            e.preventDefault();
            if (SAP.dirty && SAP.dirty.get()) { status('Guarda primero los cambios: se contabiliza lo guardado', 'warn'); return; }
            SAP.confirm({ title: 'Contabilizar diferencias', message: 'Se generará un ajuste de inventario por cada posición del catálogo con diferencia. El documento quedará de solo lectura.', confirmLabel: 'Contabilizar' })
                .then(function (ok) { if (ok) document.getElementById('ivdPost').submit(); });
        } else if (id === 'delete') {
            e.preventDefault();
            if (!C.urls || !C.urls.destroy) return;
            SAP.confirm({ title: 'Eliminar documento de inventario', message: 'Se eliminará el documento con todas sus posiciones. Solo se borran documentos sin contabilizar.', confirmLabel: 'Eliminar', danger: true })
                .then(function (ok) {
                    if (!ok) return;
                    SAP.fetchJson(C.urls.destroy, { method: 'DELETE' }).then(function (r) {
                        if (r.ok && r.data && r.data.redirect) { if (SAP.dirty) SAP.dirty.set(false); window.location.href = r.data.redirect; }
                        else status((r.data && r.data.message) || 'No se pudo eliminar', 'bad');
                    });
                });
        }
    });

    paintPos();
})();
