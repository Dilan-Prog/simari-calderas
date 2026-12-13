/*
 * Asistente «Importar productos» (vista SAP). 4 pasos: Archivo → Mapear
 * columnas → Validar → Confirmar e importar. Nada se guarda hasta el paso 4;
 * la importación va en lotes de 200 filas (una petición por lote).
 * Rutas en #sapImportConfig. ES2017, sin dependencias.
 */
(function () {
    'use strict';
    var root = document.getElementById('sapImport');
    if (!root) return;
    var cfg = JSON.parse(document.getElementById('sapImportConfig').textContent);
    var SAP = window.SAP || {};
    var $ = function (sel) { return root.querySelector(sel); };
    var $$ = function (sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var csrf = function () { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; };
    var route = function (name) { return cfg.routes[name].replace('__UUID__', state.uuid || ''); };
    var fieldLabel = {};
    cfg.fields.forEach(function (f) { fieldLabel[f.id] = f.label; });

    var state = {
        step: 1, mode: root.getAttribute('data-default-mode') || 'upsert', uuid: null, file: null,
        columns: [], validation: null, filter: 'all', inlineFix: false, edits: {}, running: false, stop: false, finished: false
    };

    function http(url, opts) {
        opts = opts || {};
        if (SAP.fetchJson) return SAP.fetchJson(url, opts);
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() };
        var body = opts.body;
        if (body && !(body instanceof FormData)) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
        return fetch(url, { method: opts.method || 'GET', headers: headers, body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, status: r.status, data: d }; }); });
    }
    function status(msg, tone, opts) { if (SAP.status) SAP.status(msg, tone, opts); }
    function confirmBox(o) { return SAP.confirm ? SAP.confirm(o) : Promise.resolve(window.confirm(o.message || o.title)); }
    function firstError(res) {
        var d = res.data || {};
        if (d.errors) { var k = Object.keys(d.errors)[0]; if (k) return d.errors[k][0]; }
        return d.message || 'Ocurrió un error (' + res.status + ').';
    }

    // ── navegación ──────────────────────────────────────────────
    function go(step) {
        state.step = step;
        $$('[data-step]').forEach(function (s) { s.hidden = Number(s.getAttribute('data-step')) !== step; });
        $$('[data-step-tab]').forEach(function (t) {
            var n = Number(t.getAttribute('data-step-tab'));
            t.classList.toggle('is-active', n === step);
            t.classList.toggle('is-done', n < step);
        });
        $('[data-step-label]').textContent = 'Paso ' + step + ' de 4';
        if (step === 2) renderMapping();
        if (step === 4) renderConfirm();
        updateNav();
    }
    function updateNav() {
        var prev = $('[data-prev]'), next = $('[data-next]');
        prev.disabled = state.step === 1 || state.running || state.finished;
        next.textContent = state.step === 4 ? ($('[data-simulate]').checked ? 'Simular' : 'Importar') : 'Siguiente';
        var ok = false;
        if (state.step === 1) ok = !!state.uuid;
        else if (state.step === 2) ok = mappingProblems().length === 0;
        else if (state.step === 3) ok = !!state.validation && (state.validation.counts.create + state.validation.counts.update) > 0;
        else if (state.step === 4) ok = !state.running && !state.finished;
        next.disabled = !ok;
        next.hidden = state.finished;
    }

    $('[data-prev]').addEventListener('click', function () { if (state.step > 1) go(state.step - 1); });
    $('[data-next]').addEventListener('click', function () {
        if (state.step === 1) return go(2);
        if (state.step === 2) return validate().then(function (ok) { if (ok) go(3); });
        if (state.step === 3) return go(4);
        if (state.step === 4) return $('[data-simulate]').checked ? simulate() : runImport();
    });

    // ── paso 1: modo y archivo ──────────────────────────────────
    function syncModes() {
        $$('input[name="sapImpMode"]').forEach(function (r) {
            r.checked = r.value === state.mode;
            r.closest('.sap-imp__mode').classList.toggle('is-checked', r.checked);
        });
    }
    $$('input[name="sapImpMode"]').forEach(function (r) {
        r.addEventListener('change', function () {
            state.mode = r.value; syncModes();
            if (state.validation) state.validation = null;
        });
    });
    syncModes();

    var drop = $('[data-drop]'), input = $('[data-file-input]');
    drop.addEventListener('click', function () { input.click(); });
    drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) { if (e.dataTransfer.files[0]) upload(e.dataTransfer.files[0]); });
    input.addEventListener('change', function () { if (input.files[0]) upload(input.files[0]); input.value = ''; });

    function fileError(msg) { var el = $('[data-file-error]'); el.textContent = msg || ''; el.hidden = !msg; }
    function upload(file) {
        fileError('');
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (['xlsx', 'xls', 'csv'].indexOf(ext) === -1) return fileError('El archivo debe ser .xlsx, .xls o .csv.');
        if (file.size > 5 * 1024 * 1024) return fileError('El archivo pesa más de 5 MB. Divídelo en dos.');
        discardServer();
        var fd = new FormData();
        fd.append('file', file); fd.append('mode', state.mode);
        status('Leyendo el archivo…', 'info');
        http(cfg.routes.upload, { method: 'POST', body: fd }).then(function (res) {
            if (!res.ok) { status('', 'info'); return fileError(firstError(res)); }
            var d = res.data;
            state.uuid = d.uuid; state.file = d.file; state.columns = d.columns.map(function (c) { c.autoField = c.field; c.autoStatus = c.status; return c; }); state.edits = {}; state.validation = null;
            var card = $('[data-file-card]');
            card.hidden = false;
            card.innerHTML = '<b>' + esc(d.file.name) + '</b><span>' + d.file.rows + ' filas</span><span>' + d.file.columns + ' columnas</span>' +
                '<span>Hoja «' + esc(d.file.sheet) + '»</span><span>' + (d.file.size / 1024).toFixed(0) + ' KB</span>';
            status('Archivo leído: ' + d.file.rows + ' filas.', 'ok', { timeout: 4000 });
            updateNav();
        });
    }

    // ── paso 2: mapeo ───────────────────────────────────────────
    var STATUS_LABEL = { exact: ['exacta', 'ok'], similar: ['Parecida · revisa', 'warn'], manual: ['Asignada por ti', 'info'], ignored: ['Ignorada', 'mute'], none: ['Sin coincidencia', 'mute'] };
    function mappingProblems() {
        var count = {}, probs = [];
        state.columns.forEach(function (c) { if (c.field) count[c.field] = (count[c.field] || 0) + 1; });
        Object.keys(count).forEach(function (f) { if (count[f] > 1) probs.push('«' + fieldLabel[f] + '» está asignado a ' + count[f] + ' columnas.'); });
        (cfg.required[state.mode] || ['sku']).forEach(function (f) { if (!count[f]) probs.push('Falta la columna obligatoria «' + fieldLabel[f] + '».'); });
        return probs;
    }
    function renderMapping() {
        var count = {};
        state.columns.forEach(function (c) { if (c.field) count[c.field] = (count[c.field] || 0) + 1; });
        var options = '<option value="">— Ignorar columna —</option>' + cfg.fields.map(function (f) {
            return '<option value="' + f.id + '">' + esc(f.label) + ((cfg.required[state.mode] || []).indexOf(f.id) > -1 ? ' *' : '') + '</option>';
        }).join('');
        $('[data-map-body]').innerHTML = state.columns.map(function (c, i) {
            var st = c.field && count[c.field] > 1 ? ['Campo repetido', 'err'] : (STATUS_LABEL[c.status] || STATUS_LABEL.none);
            return '<tr><td><b>' + esc(c.header) + '</b></td><td>' + esc(c.sample || '') + '</td>' +
                '<td><select data-map-col="' + i + '" class="sap-input" style="min-width:200px">' + options + '</select></td>' +
                '<td><span class="sap-imp__tag sap-imp__tag--' + st[1] + '">' + st[0] + '</span></td></tr>';
        }).join('');
        $$('[data-map-col]').forEach(function (sel) {
            var c = state.columns[Number(sel.getAttribute('data-map-col'))];
            sel.value = c.field || '';
            sel.addEventListener('change', function () {
                var prev = c.field;
                c.field = sel.value || null;
                c.status = c.field ? 'manual' : (prev ? 'ignored' : 'none');
                state.validation = null;
                renderMapping();
            });
        });
        var probs = mappingProblems(), err = $('[data-map-error]');
        err.innerHTML = probs.map(esc).join('<br>'); err.hidden = probs.length === 0;
        updateNav();
    }
    $('[data-automap]').addEventListener('click', function () {
        // Vuelve a la detección automática que hizo el servidor al leer el archivo.
        state.columns.forEach(function (c) { c.field = c.autoField; c.status = c.autoStatus; });
        state.validation = null;
        renderMapping();
    });

    function mappingPayload() {
        var m = {};
        state.columns.forEach(function (c) { m[c.index] = c.field || ''; });
        return m;
    }

    // ── paso 3: validar ─────────────────────────────────────────
    function validate(extraEdits) {
        status('Validando filas…', 'info');
        return http(route('validate'), { method: 'POST', body: { mode: state.mode, mapping: mappingPayload(), edits: extraEdits || {} } }).then(function (res) {
            if (!res.ok) {
                var d = res.data || {};
                var msg = d.mapping_check ? [].concat(d.mapping_check.missing.map(function (f) { return 'Falta «' + f + '».'; }), d.mapping_check.duplicates.map(function (f) { return '«' + f + '» repetido.'; })).join(' ') : firstError(res);
                status(msg, 'error');
                return false;
            }
            state.validation = res.data;
            var c = res.data.counts;
            status('Validación lista: ' + c.ready + ' listas, ' + c.warning + ' con advertencia, ' + c.error + ' con error.', c.error ? 'warning' : 'ok', { timeout: 5000 });
            renderValidation();
            return true;
        });
    }
    var ACTION_LABEL = { create: 'Crear', update: 'Actualizar', skip: 'Se omitirá' };
    var COLS = ['sku', 'nombre', 'categoria', 'marca', 'tipo_material', 'precio', 'stock'];
    var COL_FIELD = { categoria: 'categoria_principal' };
    function renderValidation() {
        var v = state.validation;
        if (!v) return;
        var c = v.counts;
        $('[data-val-summary]').innerHTML = '<span class="sap-imp__tag sap-imp__tag--ok">' + c.ready + ' listas</span> ' +
            '<span class="sap-imp__tag sap-imp__tag--warn">' + c.warning + ' con advertencia</span> ' +
            '<span class="sap-imp__tag sap-imp__tag--err">' + c.error + ' con error</span>';
        $('[data-errors-download]').href = route('errors');
        $('[data-errors-download]').hidden = c.error === 0;
        var rows = v.rows.filter(function (r) { return state.filter === 'all' || r.status === state.filter; });
        $('[data-val-body]').innerHTML = rows.slice(0, 1000).map(function (r) {
            var tag = r.status === 'error' ? ['Error', 'err'] : (r.status === 'warning' ? ['Advertencia', 'warn'] : ['Lista', 'ok']);
            var cells = COLS.map(function (col) {
                var field = COL_FIELD[col] || col;
                var err = r.errors[field], warn = r.warnings[field];
                var val = r.values[col];
                var inner = state.inlineFix && err
                    ? '<input class="sap-imp__cell-input" data-fix-row="' + r.row + '" data-fix-field="' + field + '" value="' + esc(val) + '">'
                    : esc(val);
                return '<td class="' + (err ? 'sap-imp__cell-err' : (warn ? 'sap-imp__cell-warn' : '')) + '">' + inner +
                    (err ? '<span class="sap-imp__msg">' + esc(err) + '</span>' : '') +
                    (warn && !err ? '<span class="sap-imp__msg sap-imp__msg--warn">' + esc(warn) + '</span>' : '') + '</td>';
            }).join('');
            var other = [];
            Object.keys(r.errors).forEach(function (f) { if (COLS.indexOf(f) === -1 && f !== 'categoria_principal') other.push('<span class="sap-imp__msg">' + esc(fieldLabel[f] || f) + ': ' + esc(r.errors[f]) + '</span>'); });
            Object.keys(r.warnings).forEach(function (f) { if (COLS.indexOf(f) === -1 && f !== 'categoria_principal') other.push('<span class="sap-imp__msg sap-imp__msg--warn">' + esc(fieldLabel[f] || f) + ': ' + esc(r.warnings[f]) + '</span>'); });
            return '<tr><td>' + r.row + '</td><td><span class="sap-imp__tag sap-imp__tag--' + tag[1] + '">' + tag[0] + '</span>' +
                (r.edited ? ' <span class="sap-imp__tag sap-imp__tag--info">Corregida en línea</span>' : '') + '</td><td>' + ACTION_LABEL[r.action] + '</td>' + cells + '<td>' + other.join('') + '</td></tr>';
        }).join('') || '<tr><td colspan="11" style="text-align:center;color:#6b7280;padding:20px">Sin filas en este filtro.</td></tr>';
        $$('[data-fix-row]').forEach(function (inp) {
            inp.addEventListener('change', function () {
                var e = {}; e[inp.getAttribute('data-fix-row')] = {}; e[inp.getAttribute('data-fix-row')][inp.getAttribute('data-fix-field')] = inp.value;
                validate(e);
            });
        });
        updateNav();
    }
    $$('[data-val-tabs] button').forEach(function (b) {
        b.addEventListener('click', function () {
            state.filter = b.getAttribute('data-filter');
            $$('[data-val-tabs] button').forEach(function (x) { x.classList.toggle('is-active', x === b); });
            renderValidation();
        });
    });
    $('[data-inline-fix]').addEventListener('click', function () {
        state.inlineFix = !state.inlineFix;
        this.classList.toggle('sap-imp__btn--primary', state.inlineFix);
        renderValidation();
    });

    // ── paso 4: confirmar e importar ────────────────────────────
    function renderConfirm() {
        var c = state.validation.counts;
        var tiles = [['Filas en el archivo', c.total], ['Nuevos', c.create], ['Actualizaciones', c.update], ['Con advertencia', c.warning], ['Con error', c.error]];
        $('[data-tiles]').innerHTML = tiles.map(function (t) { return '<div class="sap-imp__tile"><b>' + t[1] + '</b><span>' + t[0] + '</span></div>'; }).join('');
        var what = [];
        if (c.create) what.push('Se crearán ' + c.create + ' productos nuevos.');
        if (c.update) what.push('Se actualizarán ' + c.update + ' productos existentes (solo las celdas con dato).');
        if (c.error) what.push('Se omitirán ' + c.error + ' filas con error.');
        what.push('Se guarda en lotes de 200 filas; las imágenes por URL se descargan al final de cada lote.');
        what.push('Los cambios quedan en el historial de cada producto con origen «Importación».');
        what.push('Podrás deshacer la importación completa durante 15 minutos.');
        $('[data-what]').innerHTML = what.map(function (w) { return '<li>' + esc(w) + '</li>'; }).join('');
    }
    $('[data-simulate]').addEventListener('change', updateNav);

    function simulate() {
        http(route('run'), { method: 'POST', body: { simulate: 1 } }).then(function (res) {
            $('[data-sim-result]').textContent = res.ok ? res.data.message : firstError(res);
            status(res.ok ? res.data.message : firstError(res), res.ok ? 'ok' : 'error', { timeout: 6000 });
        });
    }

    function runImport() {
        state.running = true; state.stop = false;
        $('[data-confirm]').hidden = true; $('[data-progress]').hidden = false;
        updateNav();
        var total = state.validation.counts.total;
        var step = function (offset) {
            if (state.stop) return finish(null, 'Importación detenida. Lo procesado hasta el lote anterior sí se guardó.');
            $('[data-progress-msg]').textContent = 'Guardando filas (lotes de 200)… ' + offset + ' de ' + total;
            return http(route('run'), { method: 'POST', body: { offset: offset } }).then(function (res) {
                if (!res.ok) return finish(null, firstError(res));
                var d = res.data;
                $('[data-progress-bar]').style.width = Math.round(d.processed * 100 / Math.max(1, d.total)) + '%';
                if (d.done) {
                    $('[data-progress-msg]').textContent = 'Actualizando la tienda…';
                    state.undo = d.undo || null;
                    return finish(d.results, null);
                }
                return step(d.next_offset);
            });
        };
        step(0);
    }
    $('[data-stop]').addEventListener('click', function () {
        confirmBox({ title: '¿Detener la importación?', message: 'Se termina el lote en curso y no se procesan los siguientes. Lo ya guardado se queda.', confirmLabel: 'Detener', danger: true })
            .then(function (ok) { if (ok) state.stop = true; });
    });

    function finish(results, error) {
        state.running = false; state.finished = !!results;
        $('[data-progress]').hidden = true;
        if (error) {
            $('[data-confirm]').hidden = false;
            status(error, 'error');
            updateNav();
            return;
        }
        $('[data-results]').hidden = false;
        var li = function (p) { return '<li><a href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.sku) + '</a> · ' + esc(p.name) + '</li>'; };
        $('[data-res-created-n]').textContent = results.created.length;
        $('[data-res-updated-n]').textContent = results.updated.length;
        $('[data-res-skipped-n]').textContent = results.skipped.length;
        $('[data-res-created]').innerHTML = results.created.map(li).join('');
        $('[data-res-updated]').innerHTML = results.updated.map(li).join('');
        $('[data-res-skipped]').innerHTML = results.skipped.map(function (s) { return '<li>Fila ' + s.row + ' · ' + esc(s.sku || '(sin SKU)') + ': ' + esc(s.reason) + '</li>'; }).join('');
        var extra = [];
        if (results.image_failures.length) extra.push(results.image_failures.length + ' imágenes no se pudieron descargar: ' + results.image_failures.map(function (f) { return f.sku; }).join(', '));
        if (results.warnings.length) extra.push(results.warnings.length + ' categorías adicionales no reconocidas.');
        $('[data-res-extra]').textContent = extra.join(' ');
        state.uuid = null;
        startUndo();
        status('Importación terminada: ' + results.created.length + ' creados, ' + results.updated.length + ' actualizados, ' + results.skipped.length + ' omitidos.', 'ok');
        updateNav();
    }

    // ── deshacer (15 min) ───────────────────────────────────────
    var undoTimer = null;
    function startUndo() {
        var box = $('[data-undo]');
        if (!state.undo || !state.undo.url) { box.hidden = true; return; }
        var until = new Date(state.undo.until).getTime();
        var tick = function () {
            var left = Math.max(0, Math.floor((until - Date.now()) / 1000));
            $('[data-undo-left]').textContent = Math.floor(left / 60) + ':' + ('0' + (left % 60)).slice(-2);
            if (left <= 0) { clearInterval(undoTimer); box.hidden = true; state.undo = null; }
        };
        box.hidden = false;
        tick();
        clearInterval(undoTimer);
        undoTimer = setInterval(tick, 1000);
    }
    $('[data-undo-run]').addEventListener('click', function () {
        if (!state.undo) return;
        confirmBox({ title: '¿Deshacer la importación?', message: 'Se eliminan los productos que creó (si nadie los usa ni los modificó) y los que actualizó regresan a sus valores anteriores. Las imágenes y categorías adicionales de los actualizados no se revierten.', confirmLabel: 'Deshacer importación', cancelLabel: 'Conservar', danger: true })
            .then(function (ok) {
                if (!ok) return;
                var btn = $('[data-undo-run]');
                btn.disabled = true; btn.textContent = 'Deshaciendo…';
                http(state.undo.url, { method: 'POST', body: {} }).then(function (res) {
                    btn.disabled = false; btn.textContent = 'Deshacer importación';
                    if (!res.ok) { status(firstError(res), 'error'); return; }
                    clearInterval(undoTimer);
                    state.undo = null;
                    $('[data-undo]').hidden = true;
                    var d = res.data, out = $('[data-undo-result]');
                    out.hidden = false;
                    out.innerHTML = '<b>' + esc(d.message) + '</b>' + (d.skipped && d.skipped.length
                        ? '<ul>' + d.skipped.map(function (s) { return '<li>' + esc(s.sku || ('#' + s.id)) + (s.name ? ' · ' + esc(s.name) : '') + ': ' + esc(s.reason) + '</li>'; }).join('') + '</ul>' : '');
                    status(d.message, 'ok', { timeout: 10000 });
                });
            });
    });

    // ── cancelar ────────────────────────────────────────────────
    function discardServer() {
        if (state.uuid) http(route('discard'), { method: 'DELETE' });
        state.uuid = null;
    }
    function cancel() {
        if (state.running) return;
        if (!state.uuid || state.finished) { window.location.href = cfg.listUrl; return; }
        confirmBox({ title: '¿Cancelar la importación?', message: 'Se descarta el archivo y no se guarda nada.', confirmLabel: 'Cancelar importación', cancelLabel: 'Seguir', danger: true })
            .then(function (ok) { if (ok) { discardServer(); window.location.href = cfg.listUrl; } });
    }
    document.addEventListener('sap:action', function (e) {
        if (e.detail && e.detail.id === 'import-cancel') cancel();
    });
    // Esc lo convierte el shell en la acción import-cancel (atajo del botón).
    window.addEventListener('beforeunload', function (e) {
        if (state.running) { e.preventDefault(); e.returnValue = ''; }
    });

    go(1);
})();
