/*
 * Asistente «Importar productos» (vista SAP). 4 pasos: Archivo → Mapear
 * columnas → Validar → Confirmar e importar. Nada se guarda hasta el paso 4;
 * la importación va en lotes de 200 filas (una petición por lote) y se puede
 * deshacer durante 15 minutos. Marcado y textos: ProductosImportar.dc.html.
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

    // Íconos del diseño (trazos de 24×24).
    var I = {
        ok: 'M20 6 9 17l-5-5', x: 'M18 6 6 18M6 6l12 12',
        warn: 'M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z',
        bad: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM15 9l-6 6M9 9l6 6',
        info: 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM12 16v-4M12 8h.01',
        plus: 'M5 12h14M12 5v14',
        pencil: 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4',
        merge: 'M8 3v6a4 4 0 0 0 4 4h4M16 9l4 4-4 4M8 21v-4',
        play: 'M12 15V3M7 8l5-5 5 5M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4',
        flask: 'M9 3h6M10 3v6L4.5 18.5A2 2 0 0 0 6.2 21.5h11.6a2 2 0 0 0 1.7-3L14 9V3',
        download: 'M12 15V3M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5',
        arrow: 'M5 12h14M13 6l6 6-6 6'
    };
    function svg(d, size, sw, stroke, style) {
        return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="' + (stroke || 'currentColor') + '" stroke-width="' + (sw || 2) +
            '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' + (style ? ' style="' + style + '"' : '') + '><path d="' + d + '"></path></svg>';
    }

    var STEPS = ['Archivo', 'Mapear columnas', 'Validar', 'Confirmar e importar'];
    var MODES = {
        create: { t: 'Crear nuevos', icon: I.plus },
        update: { t: 'Actualizar existentes por SKU', icon: I.pencil },
        upsert: { t: 'Crear y actualizar', icon: I.merge }
    };
    var RULES = {
        create: [['SKU interno, Descripción, Categoría principal, Marca y Precio ', 'son obligatorios en cada fila.', 'bad'], ['SKU repetido: ', 'si ya existe en el sistema, esa fila se rechaza.', 'bad']],
        update: [['Vacío = no cambia: ', 'una celda vacía nunca borra el valor actual.', 'ok'], ['SKU interno obligatorio: ', 'identifica el producto. Si no existe, la fila se omite.', 'bad'], ['Imagen URL ', 'se descarga al final; si la URL no responde, el producto se actualiza sin ella.', 'info']],
        upsert: [['Productos nuevos: ', 'SKU interno, Descripción, Categoría principal, Marca y Precio obligatorios.', 'bad'], ['Productos existentes: ', 'vacío = no cambia; nunca se borra un valor.', 'ok'], ['Imagen URL ', 'se descarga al final; si la URL no responde, el producto se importa sin ella.', 'info']]
    };
    var COMMON = [
        ['Tipo de material ', '(columna tipo_material) va por código (FERT, ERSA…) o por nombre del catálogo. Vacío al crear = Producto terminado.', 'warn'],
        ['Marca y categoría ', 'deben existir ya en el sistema, con el nombre exacto.', 'warn'],
        ['Precio ', 'acepta 10000 o $10,000.00; Stock y Punto de reorden, enteros.', 'info'],
        ['No renombres ', 'la hoja «Productos» ni sus columnas.', 'info']
    ];
    var TONE_RULE = { ok: ['#15803d', I.ok], bad: ['#b91c1c', I.warn], warn: ['#a16207', I.warn], info: ['#1d4ed8', I.info] };

    var state = {
        step: 1, maxStep: 1, mode: root.getAttribute('data-default-mode') || 'upsert', uuid: null, file: null,
        columns: [], validation: null, filter: 'all', inlineFix: false, running: false, stop: false,
        phase: 'idle', // idle | running | simdone | done | undone
        results: null, undo: null, finishedAt: null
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
    function fmtInt(n) { return Number(n || 0).toLocaleString('es-MX'); }
    function plural(n, one, many) { return n === 1 ? one : many; }
    function finished() { return state.phase === 'done' || state.phase === 'undone'; }
    function busy() { return state.phase === 'running'; }

    // ── navegación ──────────────────────────────────────────────
    function canNext(step) {
        if (step === 1) return !!state.uuid;
        if (step === 2) return mappingProblems().ok;
        if (step === 3) return !!state.validation && (state.validation.counts.create + state.validation.counts.update) > 0;
        return false;
    }
    function go(step, quiet) {
        state.step = step;
        state.maxStep = Math.max(state.maxStep, step);
        if (step !== 3) { state.inlineFix = false; }
        $$('[data-step]').forEach(function (s) { s.hidden = Number(s.getAttribute('data-step')) !== step; });
        if (step === 2) renderMapping();
        if (step === 3) renderValidation();
        if (step === 4) renderConfirm();
        if (!quiet) status('Paso ' + step + ' de 4: ' + STEPS[step - 1], 'info');
        updateNav();
        window.scrollTo(0, 0);
    }
    function renderStepper() {
        $$('[data-step-tab]').forEach(function (t) {
            var n = Number(t.getAttribute('data-step-tab'));
            var cur = n === state.step;
            var done = n < state.step || (finished() && n === 4);
            var reach = n <= state.maxStep;
            t.classList.toggle('is-cur', cur);
            t.classList.toggle('is-done', done);
            t.disabled = busy() || finished() || cur || !reach;
            if (cur) t.setAttribute('aria-current', 'step'); else t.removeAttribute('aria-current');
            t.setAttribute('aria-label', 'Paso ' + n + ': ' + STEPS[n - 1] + (done ? ' (completado)' : (cur ? ' (actual)' : '')));
            t.querySelector('[data-step-num]').hidden = done;
            t.querySelector('[data-step-check]').hidden = !done;
        });
        $$('[data-step-line]').forEach(function (l) { l.classList.toggle('is-done', Number(l.getAttribute('data-step-line')) < state.step); });
    }
    function hint() {
        var s = state.step;
        if (s === 1) return state.uuid ? 'Archivo listo. Sigue para revisar cómo se leyeron las columnas.' : 'Elige el modo y sube tu archivo para continuar.';
        if (s === 2) {
            var p = mappingProblems();
            if (p.missing.length) return 'Falta asignar: ' + p.missing.map(function (f) { return fieldLabel[f]; }).join(', ') + '.';
            if (p.dup.length) return 'Hay un campo asignado a dos columnas: ' + p.dup.map(function (f) { return fieldLabel[f]; }).join(', ') + '.';
            return p.review ? p.review + ' ' + plural(p.review, 'columna parecida', 'columnas parecidas') + ': confirma que el campo es el correcto.' : 'Todas las columnas obligatorias están asignadas.';
        }
        if (s === 3) {
            if (!state.validation) return 'Validando filas…';
            var e = state.validation.counts.error;
            return e ? e + ' ' + plural(e, 'fila con error se omitirá', 'filas con error se omitirán') + ' si no las corriges. Las advertencias se importan igual.' : 'Sin errores: todas las filas se pueden importar.';
        }
        if (busy()) return 'No cierres esta pestaña; te avisaremos al terminar.';
        if (state.phase === 'done') return 'Revisa los productos creados o deshaz la importación mientras esté disponible.';
        if (state.phase === 'undone') return 'La importación se revirtió.';
        if (state.phase === 'simdone') return 'Simulación lista: nada se guardó.';
        return 'Revisa el resumen y confirma.';
    }
    function updateNav() {
        renderStepper();
        var s = state.step;
        var nexts = { 1: 'Siguiente: Mapear columnas', 2: 'Siguiente: Validar', 3: 'Siguiente: Confirmar' };
        var next = $('[data-next]');
        next.hidden = s === 4;
        next.disabled = !canNext(s);
        $('[data-next-label]').textContent = nexts[s] || '';
        $('[data-prev]').hidden = !(s > 1 && !busy() && !finished());
        $('[data-go-list]').hidden = !(s === 4 && state.phase === 'done');
        $('[data-foot-new]').hidden = !(s === 4 && state.phase === 'done');
        $('[data-step-label]').textContent = 'Paso ' + s + ' de 4 · ' + STEPS[s - 1];
        var h = $('[data-hint]');
        h.textContent = hint();
        h.classList.toggle('is-bad', s === 2 && !mappingProblems().ok);
        if (SAP.actions && SAP.actions.setEnabled) {
            try { SAP.actions.setEnabled('back', !busy()); SAP.actions.setEnabled('import-cancel', !finished()); } catch (e) { /* opcional */ }
        }
    }

    $('[data-prev]').addEventListener('click', function () { if (state.step > 1) go(state.step - 1); });
    $('[data-next]').addEventListener('click', function () {
        if (!canNext(state.step)) return;
        if (state.step === 1) return go(2);
        if (state.step === 2) return validate().then(function (ok) { if (ok) go(3, true); });
        if (state.step === 3) return go(4);
    });
    $$('[data-step-tab]').forEach(function (t) {
        t.addEventListener('click', function () {
            var n = Number(t.getAttribute('data-step-tab'));
            if (t.disabled || n === state.step) return;
            if (n === 3 && !state.validation) return validate().then(function (ok) { if (ok) go(3, true); });
            go(n);
        });
    });

    // ── paso 1: modo y archivo ──────────────────────────────────
    function syncModes() {
        var m = MODES[state.mode];
        $$('input[name="sapImpMode"]').forEach(function (r) {
            r.checked = r.value === state.mode;
            r.closest('.io-mode').classList.toggle('is-on', r.checked);
        });
        $('[data-mode-badge]').innerHTML = svg(m.icon, 13) + '<span>' + esc(m.t) + '</span>';
        $$('[data-mode-name]').forEach(function (el) { el.textContent = m.t; });
        var tpls = state.mode === 'create' ? ['create'] : (state.mode === 'update' ? ['update'] : ['create', 'update']);
        tpls.push('pdf');
        // «Descargar productos para crear y actualizar» con filtro personalizado (18 dic 2026).
        if (state.mode !== 'create' && cfg.downloadFilter) tpls.unshift('filtered');
        $('[data-tpls]').innerHTML = tpls.map(function (k) {
            if (k === 'filtered') {
                return '<button type="button" class="io-tpl io-tpl--pri" data-dl-filter>' + svg(I.download, 18) +
                    '<span class="io-tpl__txt"><span class="io-tpl__t">Descargar productos con filtro (.xlsx)</span>' +
                    '<span class="io-tpl__d">Elige marcas, categorías, proveedores, rango de precio o campos vacíos/en 0. Trae todos los campos que se pueden importar; rellénalos y súbelo aquí con «Crear y actualizar».</span></span></button>';
            }
            var t = cfg.templates[k];
            return '<a class="io-tpl" href="' + esc(t.url) + '" data-tpl="' + k + '">' + svg(I.download, 18) +
                '<span class="io-tpl__txt"><span class="io-tpl__t">' + esc(t.t) + '</span><span class="io-tpl__d">' + esc(t.d) + '</span></span></a>';
        }).join('');
        $('[data-rules]').innerHTML = RULES[state.mode].concat(COMMON).map(function (r) {
            var t = TONE_RULE[r[2]];
            return '<li>' + svg(t[1], 14, 2.4, t[0]) + '<span><b>' + esc(r[0]) + '</b>' + esc(r[1]) + '</span></li>';
        }).join('');
    }
    $$('input[name="sapImpMode"]').forEach(function (r) {
        r.addEventListener('change', function () {
            state.mode = r.value; syncModes();
            state.validation = null;
            if (state.step === 1 && state.maxStep > 2) state.maxStep = 2;
            status('Modo: ' + MODES[state.mode].t, 'info');
            updateNav();
        });
    });
    $('[data-tpls]').addEventListener('click', function (e) {
        if (e.target.closest('[data-dl-filter]')) { openDownloadFilter(); return; }
        var a = e.target.closest('[data-tpl]');
        if (a) status('Descargando «' + cfg.templates[a.getAttribute('data-tpl')].t + '»…', 'ok', { timeout: 4000 });
    });

    var drop = $('[data-drop]'), input = $('[data-file-input]');
    ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); $('[data-drop-text]').textContent = 'Suelta el archivo aquí'; });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); $('[data-drop-text]').textContent = 'Arrastra tu archivo aquí'; });
    });
    drop.addEventListener('drop', function (e) { if (e.dataTransfer.files[0]) upload(e.dataTransfer.files[0]); });
    input.addEventListener('change', function () { if (input.files[0]) upload(input.files[0]); input.value = ''; });

    function fileError(msg) { $('[data-file-error-text]').textContent = msg || ''; $('[data-file-error]').hidden = !msg; }
    function showFile(show) {
        $('[data-file-card]').hidden = !show;
        drop.hidden = show;
    }
    function upload(file) {
        fileError('');
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (['xlsx', 'xls', 'csv'].indexOf(ext) === -1) { status('Archivo no válido', 'error'); return fileError('El archivo debe ser de tipo .xlsx, .xls o .csv. «' + file.name + '» no se puede leer.'); }
        if (file.size > 5 * 1024 * 1024) { status('Archivo demasiado grande', 'error'); return fileError('El archivo pesa más de 5 MB. Divídelo en dos.'); }
        discardServer();
        var fd = new FormData();
        fd.append('file', file); fd.append('mode', state.mode);
        status('Leyendo el archivo…', 'info');
        http(cfg.routes.upload, { method: 'POST', body: fd }).then(function (res) {
            if (!res.ok) { status('Archivo no válido', 'error'); return fileError(firstError(res)); }
            var d = res.data;
            state.uuid = d.uuid; state.file = d.file; state.validation = null; state.maxStep = 1;
            state.columns = d.columns.map(function (c) { c.autoField = c.field; c.autoStatus = c.status; return c; });
            $('[data-file-name]').textContent = d.file.name;
            $('[data-file-meta]').textContent = fmtInt(d.file.rows) + ' filas · ' + d.file.columns + ' columnas · hoja «' + d.file.sheet + '» · ' + Math.max(1, Math.round(d.file.size / 1024)) + ' KB';
            showFile(true);
            status('Archivo leído: ' + fmtInt(d.file.rows) + ' filas en la hoja «' + d.file.sheet + '»', 'ok', { timeout: 4000 });
            updateNav();
        });
    }
    $('[data-file-remove]').addEventListener('click', function () {
        discardServer();
        state.file = null; state.columns = []; state.validation = null; state.maxStep = 1;
        showFile(false);
        status('Archivo quitado', 'info');
        updateNav();
    });

    // ── paso 2: mapeo ───────────────────────────────────────────
    function counts() {
        var count = {};
        state.columns.forEach(function (c) { if (c.field) count[c.field] = (count[c.field] || 0) + 1; });
        return count;
    }
    function requiredFields() { return cfg.required[state.mode] || ['sku']; }
    function mappingProblems() {
        var count = counts();
        var dup = Object.keys(count).filter(function (f) { return count[f] > 1; });
        var missing = requiredFields().filter(function (f) { return !count[f]; });
        var review = state.columns.filter(function (c) { return c.field && c.field === c.autoField && c.autoStatus === 'similar'; }).length;
        return { ok: !dup.length && !missing.length && state.columns.length > 0, dup: dup, missing: missing, review: review, count: count };
    }
    function detection(c, count) {
        if (!c.field) return c.autoField ? ['Ignorada por ti', 'neu'] : ['Sin coincidencia · se ignora', 'neu'];
        if (count[c.field] > 1) return ['Campo repetido', 'bad'];
        if (c.field === c.autoField && c.autoStatus === 'exact') return ['Detectada · exacta', 'ok'];
        if (c.field === c.autoField) return ['Parecida · revisa', 'warn'];
        return ['Asignada por ti', 'info'];
    }
    function renderMapping() {
        var p = mappingProblems(), count = p.count, req = requiredFields();
        var options = '<option value="">— Ignorar columna —</option>' + cfg.fields.map(function (f) {
            return '<option value="' + f.id + '">' + esc(f.label) + (req.indexOf(f.id) > -1 ? ' (obligatorio)' : '') + '</option>';
        }).join('');
        $('[data-map-body]').innerHTML = state.columns.map(function (c, i) {
            var st = detection(c, count);
            var dup = c.field && count[c.field] > 1;
            var tdis = !c.field && !c.autoField;
            return '<tr' + (dup ? ' class="is-dup"' : '') + '><td><div class="io-map__col"><span class="io-map__h' + (c.field ? '' : ' is-off') + '">' + esc(c.header) + '</span>' +
                '<span class="io-map__s">Ej.: ' + esc(c.sample == null || c.sample === '' ? '(vacío)' : c.sample) + '</span></div></td>' +
                '<td class="io-map__arrow">' + svg(I.arrow) + '</td>' +
                '<td><div class="io-map__sel"><select class="io-fld' + (c.field ? '' : ' is-off') + (dup ? ' is-dup' : '') + '" data-map-col="' + i + '" aria-label="Campo del sistema para la columna ' + esc(c.header) + '">' + options + '</select>' +
                (c.field && req.indexOf(c.field) > -1 ? '<span class="io-req">Obligatorio</span>' : '') + '</div></td>' +
                '<td><span class="io-chip io-chip--' + st[1] + '"><i></i>' + st[0] + '</span></td>' +
                '<td style="text-align:right"><button type="button" class="io-btn io-btn--sm" data-map-toggle="' + i + '"' + (tdis ? ' disabled' : '') + '>' + (c.field ? 'Ignorar' : 'Restaurar') + '</button></td></tr>';
        }).join('');
        $$('[data-map-col]').forEach(function (sel) {
            var c = state.columns[Number(sel.getAttribute('data-map-col'))];
            sel.value = c.field || '';
            sel.addEventListener('change', function () { setField(c, sel.value || null); });
        });
        $$('[data-map-toggle]').forEach(function (b) {
            var c = state.columns[Number(b.getAttribute('data-map-toggle'))];
            b.addEventListener('click', function () { setField(c, c.field ? null : c.autoField); });
        });
        var mapped = state.columns.filter(function (c) { return c.field; }).length;
        $('[data-map-summary]').textContent = mapped + ' de ' + state.columns.length + ' columnas asignadas · ' + p.review + ' por revisar · ' + (state.columns.length - mapped) + ' ignoradas';
        $('[data-req-list]').innerHTML = req.map(function (f) {
            var n = count[f] || 0;
            var col = state.columns.filter(function (c) { return c.field === f; })[0];
            var ok = n === 1;
            return '<div class="io-reqrow ' + (ok ? 'is-ok' : 'is-bad') + '"><span class="io-reqrow__ic">' + svg(ok ? I.ok : I.x, 13, 3) + '</span>' +
                '<b>' + esc(fieldLabel[f]) + '</b><span>' + (ok ? '← ' + esc(col.header) : (n > 1 ? 'Asignado ' + n + ' veces' : 'Falta asignar')) + '</span></div>';
        }).join('');
        var free = cfg.fields.length - Object.keys(count).length;
        $('[data-unmapped]').textContent = 'Los ' + free + ' campos del sistema sin columna en tu archivo no se tocan.';
        updateNav();
    }
    function setField(c, field) {
        var prev = c.field;
        c.field = field || null;
        c.status = c.field ? (c.field === c.autoField ? c.autoStatus : 'manual') : (prev ? 'ignored' : 'none');
        state.validation = null;
        if (state.maxStep > 2) state.maxStep = 2;
        status(c.field ? '«' + c.header + '» → ' + fieldLabel[c.field] : '«' + c.header + '» se ignorará', 'info');
        renderMapping();
    }
    $('[data-automap]').addEventListener('click', function () {
        // Vuelve a la detección automática que hizo el servidor al leer el archivo.
        state.columns.forEach(function (c) { c.field = c.autoField; c.status = c.autoStatus; });
        state.validation = null;
        if (state.maxStep > 2) state.maxStep = 2;
        status('Detección automática aplicada de nuevo', 'ok', { timeout: 4000 });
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
    var ACTION = { create: ['Crear', 'create'], update: ['Actualizar', 'update'], skip: ['Se omitirá', 'skip'] };
    var COLS = [
        { k: 'sku', f: 'sku', mono: true, w: '130px' }, { k: 'nombre', f: 'nombre', bold: true, w: '220px' },
        { k: 'categoria', f: 'categoria_principal', w: '160px' }, { k: 'marca', f: 'marca', w: '130px' },
        { k: 'tipo_material', f: 'tipo_material', w: '150px' }, { k: 'precio', f: 'precio', right: true, money: true, w: '110px' },
        { k: 'stock', f: 'stock', right: true, w: '70px' }
    ];
    var COL_FIELDS = COLS.map(function (c) { return c.f; });
    function money(v) {
        var s = String(v == null ? '' : v).replace(/[$,\s]/g, '');
        if (!/^\d+(\.\d+)?$/.test(s)) return null;
        return '$' + Number(s).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function renderValidation() {
        var v = state.validation;
        if (!v) return;
        var c = v.counts;
        $('[data-val-summary]').textContent = 'Validamos las ' + fmtInt(c.total) + ' filas contra el catálogo: ' + fmtInt(c.ready) + ' listas, ' + fmtInt(c.warning) +
            ' con advertencia (se importan) y ' + fmtInt(c.error) + ' con error (se omitirán si no las corriges).';
        ['total', 'ready', 'warning', 'error'].forEach(function (k) { var el = $('[data-count="' + k + '"]'); if (el) el.textContent = fmtInt(c[k]); });
        $$('[data-val-tabs] [data-filter]').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-filter') === state.filter ? 'true' : 'false'); });
        var dl = $('[data-errors-download]');
        dl.href = c.error ? route('errors') : '#';
        dl.toggleAttribute('aria-disabled', !c.error);
        dl.style.color = c.error ? '' : '#9ca3af';
        dl.style.pointerEvents = c.error ? '' : 'none';
        var fixBtn = $('[data-inline-fix]');
        fixBtn.disabled = c.error === 0 && !state.inlineFix;
        fixBtn.classList.toggle('is-on', state.inlineFix);
        fixBtn.setAttribute('aria-pressed', state.inlineFix ? 'true' : 'false');
        fixBtn.querySelector('span').textContent = state.inlineFix ? 'Terminar corrección' : 'Corregir en línea';
        $('[data-fix-note]').hidden = !state.inlineFix;

        var rows = v.rows.filter(function (r) {
            if (state.filter === 'all') return true;
            if (state.filter === 'error' && state.inlineFix && r.edited) return true;
            return r.status === state.filter;
        });
        var shown = rows.slice(0, 1000);
        $('[data-val-body]').innerHTML = shown.map(function (r) {
            var tag = r.status === 'error' ? ['Error', 'bad', I.x] : (r.status === 'warning' ? ['Advertencia', 'warn', I.warn] : ['Lista', 'ok', I.ok]);
            var act = ACTION[r.action] || ACTION.skip;
            var cells = COLS.map(function (col) {
                var err = r.errors[col.f], warn = r.warnings[col.f];
                var raw = r.values[col.k] == null ? '' : String(r.values[col.k]);
                var empty = raw.trim() === '';
                var inner;
                if (state.inlineFix && err) {
                    inner = '<input class="io-cellin" style="width:' + col.w + ';text-align:' + (col.right ? 'right' : 'left') + '" data-fix-row="' + r.row + '" data-fix-field="' + col.f + '" value="' + esc(raw) +
                        '" aria-label="' + esc(col.k) + ' de la fila ' + r.row + '" aria-invalid="true">';
                } else {
                    var txt = empty ? '(vacío)' : (col.money && money(raw) ? money(raw) : raw);
                    inner = '<span class="io-cell' + (col.bold && !empty ? ' io-cell--bold' : '') + (col.mono ? ' io-cell--mono' : '') + (empty ? ' io-cell--empty' : '') +
                        (err ? ' io-cell--err' : (warn ? ' io-cell--warn' : '')) + '">' + esc(txt) + '</span>';
                }
                var msg = err || warn;
                return '<td class="io-val__c" style="text-align:' + (col.right ? 'right' : 'left') + '">' + inner +
                    (msg ? '<div class="io-msg' + (err ? '' : ' io-msg--warn') + '">' + svg(err ? I.bad : I.warn, 12, 2.4) + '<span>' + esc(msg) + '</span></div>' : '') + '</td>';
            }).join('');
            // Mensajes de campos que no tienen columna en la vista previa.
            var other = [];
            Object.keys(r.errors).forEach(function (f) { if (COL_FIELDS.indexOf(f) === -1) other.push('<div class="io-msg">' + svg(I.bad, 12, 2.4) + '<span>' + esc(fieldLabel[f] || f) + ': ' + esc(r.errors[f]) + '</span></div>'); });
            Object.keys(r.warnings).forEach(function (f) { if (COL_FIELDS.indexOf(f) === -1) other.push('<div class="io-msg io-msg--warn">' + svg(I.warn, 12, 2.4) + '<span>' + esc(fieldLabel[f] || f) + ': ' + esc(r.warnings[f]) + '</span></div>'); });
            return '<tr' + (r.status === 'error' ? ' class="is-err"' : '') + '><td class="io-val__fila">' + r.row + '</td>' +
                '<td><span class="io-chip io-chip--' + tag[1] + '">' + svg(tag[2], 12, 3) + tag[0] + '</span>' +
                (r.edited && r.status !== 'error' ? '<div class="io-val__fixed">Corregida en línea</div>' : '') + other.join('') + '</td>' +
                '<td class="io-val__act io-val__act--' + act[1] + '">' + act[0] + '</td>' + cells + '</tr>';
        }).join('') || '<tr><td colspan="10" class="io-empty">No hay filas con este estatus.</td></tr>';
        $('[data-val-foot]').textContent = rows.length > shown.length
            ? 'Se muestran las primeras ' + fmtInt(shown.length) + ' de ' + fmtInt(rows.length) + ' filas. Todas se validaron igual; descarga los errores para verlos completos.'
            : 'Se muestran ' + fmtInt(shown.length) + ' de ' + fmtInt(c.total) + ' filas' + (state.filter === 'all' ? '.' : ' (filtro activo).');
        $$('[data-fix-row]').forEach(function (inp) {
            inp.addEventListener('change', function () {
                var row = inp.getAttribute('data-fix-row'), e = {};
                e[row] = {}; e[row][inp.getAttribute('data-fix-field')] = inp.value;
                status('Fila ' + row + ': ' + (fieldLabel[inp.getAttribute('data-fix-field')] || '').toLowerCase() + ' corregido; validando…', 'info');
                validate(e);
            });
        });
        updateNav();
    }
    $$('[data-val-tabs] [data-filter]').forEach(function (b) {
        b.addEventListener('click', function () {
            state.filter = b.getAttribute('data-filter');
            status('Filtro: ' + b.textContent.replace(/[\d,]+\s*$/, '').trim().toLowerCase(), 'info');
            renderValidation();
        });
    });
    $('[data-inline-fix]').addEventListener('click', function () {
        state.inlineFix = !state.inlineFix;
        if (state.inlineFix) state.filter = 'error';
        status(state.inlineFix ? 'Corrección en línea: edita las celdas con contorno rojo' : 'Corrección en línea terminada', 'info');
        renderValidation();
    });
    $('[data-errors-download]').addEventListener('click', function () {
        if (state.validation && state.validation.counts.error) status('Descargando los errores: ' + state.validation.counts.error + ' filas con el motivo en la columna «Error»…', 'ok', { timeout: 5000 });
    });

    // ── paso 4: confirmar e importar ────────────────────────────
    function imageCount() {
        return (state.validation ? state.validation.rows : []).filter(function (r) { return r.status !== 'error' && r.warnings && r.warnings.imagen_url; }).length;
    }
    function nGo() { var c = state.validation.counts; return c.create + c.update; }
    function renderConfirm() {
        var c = state.validation.counts;
        var tiles = [
            ['Filas en el archivo', c.total, 'Hoja «' + (state.file ? state.file.sheet : 'Productos') + '»', '#9ca3af'],
            ['Nuevos', c.create, 'Se crearán', '#16a34a'],
            ['Actualizaciones', c.update, 'Solo celdas llenas', '#2563eb'],
            ['Con advertencia', c.warning, 'Se importan igual', '#f59e0b'],
            ['Con error', c.error, 'Se omitirán', '#dc2626']
        ];
        $('[data-tiles]').innerHTML = tiles.map(function (t) {
            return '<div class="io-card io-tile"><span class="io-tile__l"><span class="io-dot" style="background:' + t[3] + '"></span>' + t[0] + '</span>' +
                '<span class="io-tile__v">' + fmtInt(t[1]) + '</span><span class="io-tile__s">' + esc(t[2]) + '</span></div>';
        }).join('');
        var imgs = imageCount();
        var what = [];
        if (c.create) what.push(['Se crearán ' + fmtInt(c.create) + ' ' + plural(c.create, 'producto nuevo', 'productos nuevos') + ' con el estatus de la columna «Activo».', '#16a34a']);
        if (c.update) what.push([fmtInt(c.update) + ' ' + plural(c.update, 'producto existente cambiará', 'productos existentes cambiarán') + ' solo en las celdas llenas; una celda vacía no borra nada.', '#2563eb']);
        if (c.warning) what.push([fmtInt(c.warning) + ' ' + plural(c.warning, 'fila con advertencia se importa', 'filas con advertencia se importan') + ' tal cual (p. ej. sin imagen o sin marca).', '#f59e0b']);
        if (c.error) what.push([fmtInt(c.error) + ' ' + plural(c.error, 'fila con error se omitirá', 'filas con error se omitirán') + '. Descarga los errores para corregirlas y volver a importarlas.', '#dc2626']);
        if (imgs) what.push(['Las imágenes de «Imagen URL» se descargan al final (' + imgs + ' ' + plural(imgs, 'enlace', 'enlaces') + ').', '#9ca3af']);
        what.push(['Se guarda en lotes de 200 filas y cada cambio queda en el historial del producto con origen «Importación».', '#9ca3af']);
        $('[data-what]').innerHTML = what.map(function (w) { return '<li><span class="io-dot" style="background:' + w[1] + '"></span><span>' + esc(w[0]) + '</span></li>'; }).join('');
        $('[data-sim-help]').textContent = 'Recorre las ' + fmtInt(c.total) + ' filas, comprueba marcas, categorías y tipos de material, y te da el resultado sin crear ni cambiar productos.';
        renderRun();
    }
    function renderRun() {
        var sim = $('[data-simulate]').checked;
        var go = state.validation ? nGo() : 0;
        $('[data-sim-card]').classList.toggle('is-on', sim);
        $('[data-simulate]').disabled = busy();
        $('[data-run-title]').textContent = busy() ? (state.simRun ? 'Simulando…' : 'Importando…') : 'Listo para importar';
        $('[data-idle-text]').textContent = sim ? 'La simulación recorre todo el archivo sin guardar nada. Después decides si importas de verdad.'
            : 'Se guardarán ' + fmtInt(go) + ' ' + plural(go, 'producto', 'productos') + '. Podrás deshacer la importación completa durante 15 minutos.';
        $('[data-run-icon]').innerHTML = svg(sim ? I.flask : I.play, 18);
        $('[data-run-label]').textContent = sim ? 'Simular importación' : 'Importar ' + fmtInt(go) + ' ' + plural(go, 'producto', 'productos');
        $('[data-run]').disabled = go === 0 || busy();
        $('[data-run-idle]').hidden = busy();
        $('[data-run-busy]').hidden = !busy();
        $('[data-prerun]').hidden = !(state.phase === 'idle' || busy());
        $('[data-sim-done]').hidden = state.phase !== 'simdone';
        $('[data-results]').hidden = state.phase !== 'done';
        $('[data-undone]').hidden = state.phase !== 'undone';
        updateNav();
    }
    $('[data-simulate]').addEventListener('change', renderRun);
    $('[data-run]').addEventListener('click', function () { return $('[data-simulate]').checked ? simulate() : runImport(); });
    $('[data-sim-again]').addEventListener('click', function () { state.phase = 'idle'; status('Listo para simular de nuevo', 'info'); renderRun(); });
    $('[data-run-real]').addEventListener('click', function () { $('[data-simulate]').checked = false; state.phase = 'idle'; runImport(); });

    function simulate() {
        state.simRun = true;
        status('Comprobando filas…', 'info');
        http(route('run'), { method: 'POST', body: { simulate: 1 } }).then(function (res) {
            if (!res.ok) { status(firstError(res), 'error'); return; }
            var c = res.data.counts || {};
            state.phase = 'simdone';
            $('[data-sim-text]').textContent = 'Se crearían ' + fmtInt(c.create) + ' ' + plural(c.create, 'producto', 'productos') + ', se actualizarían ' + fmtInt(c.update) +
                ' y se omitirían ' + fmtInt(c.skip) + ' ' + plural(c.skip, 'fila con error', 'filas con error') + '.';
            status(res.data.message, 'ok', { timeout: 6000 });
            renderRun();
        });
    }

    function setProgress(pct, msg, rowsTxt) {
        pct = Math.max(0, Math.min(100, Math.round(pct)));
        $('[data-progress-bar]').style.width = pct + '%';
        $('[data-progress-pct]').textContent = pct + '%';
        $('[data-progress]').setAttribute('aria-valuenow', String(pct));
        if (msg) $('[data-progress-msg]').textContent = msg;
        if (rowsTxt != null) $('[data-progress-rows]').textContent = rowsTxt;
    }
    function runImport() {
        state.simRun = false; state.stop = false; state.phase = 'running';
        var total = state.validation.counts.total;
        setProgress(0, 'Guardando filas (lotes de 200)…', 'Fila 0 de ' + fmtInt(total) + ' · 0 creados · 0 actualizados');
        renderRun();
        status('Importando…', 'info');
        var step = function (offset) {
            if (state.stop) return finish(null, 'Importación detenida. Lo procesado hasta el lote anterior sí se guardó y se puede deshacer.', true);
            return http(route('run'), { method: 'POST', body: { offset: offset } }).then(function (res) {
                if (!res.ok) return finish(null, firstError(res));
                var d = res.data;
                setProgress(d.processed * 100 / Math.max(1, d.total), null,
                    'Fila ' + fmtInt(d.processed) + ' de ' + fmtInt(d.total) + ' · ' + fmtInt(d.created) + ' creados · ' + fmtInt(d.updated) + ' actualizados');
                if (d.done) {
                    setProgress(100, 'Actualizando la tienda en línea…');
                    state.undo = d.undo || null;
                    return finish(d.results, null);
                }
                return step(d.next_offset);
            });
        };
        step(0);
    }
    $('[data-stop]').addEventListener('click', function () {
        confirmBox({ title: '¿Detener la importación?', message: 'Se termina el lote en curso y no se procesan los siguientes. Lo ya guardado se queda (podrás deshacerlo).', confirmLabel: 'Detener', cancelLabel: 'Seguir importando', danger: true })
            .then(function (ok) { if (ok) state.stop = true; });
    });

    function link(p) { return '<a class="io-link" href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(p.name || p.sku) + '</a>'; }
    function finish(results, error, stopped) {
        if (error && !results) {
            state.phase = 'idle';
            status(error, stopped ? 'warning' : 'error');
            renderRun();
            return;
        }
        state.phase = 'done';
        state.results = results;
        state.finishedAt = new Date();
        var cr = results.created.length, up = results.updated.length, sk = results.skipped.length;
        var hh = ('0' + state.finishedAt.getHours()).slice(-2) + ':' + ('0' + state.finishedAt.getMinutes()).slice(-2);
        $('[data-done-text]').textContent = fmtInt(cr) + ' ' + plural(cr, 'producto creado', 'productos creados') + ', ' + fmtInt(up) + ' ' + plural(up, 'actualizado', 'actualizados') +
            ' y ' + fmtInt(sk) + ' ' + plural(sk, 'fila omitida', 'filas omitidas') + '. Terminó a las ' + hh + (cfg.userName ? ' · ' + cfg.userName : '');
        var extra = [];
        if (results.image_failures.length) extra.push(results.image_failures.length + ' ' + plural(results.image_failures.length, 'imagen no se pudo', 'imágenes no se pudieron') + ' descargar: ' + results.image_failures.map(function (f) { return f.sku; }).join(', ') + '.');
        if (results.warnings.length) extra.push(results.warnings.length + ' ' + plural(results.warnings.length, 'categoría adicional no reconocida', 'categorías adicionales no reconocidas') + '.');
        $('[data-res-extra]').textContent = extra.join(' ');
        $('[data-res-extra]').hidden = !extra.length;
        var cols = [
            { t: 'Productos creados', n: cr, dot: '#16a34a', items: results.created.slice(0, 6).map(function (p) { return '<li>' + link(p) + '<span class="is-mono">' + esc(p.sku) + '</span></li>'; }), foot: '<a class="io-link" href="' + esc(cfg.listUrl) + '">Ver los ' + fmtInt(cr) + ' en Productos →</a>' },
            { t: 'Productos actualizados', n: up, dot: '#2563eb', items: results.updated.slice(0, 6).map(function (p) { return '<li>' + link(p) + '<span class="is-mono">' + esc(p.sku) + '</span></li>'; }), foot: '<a class="io-link" href="' + esc(cfg.listUrl) + '">Ver los ' + fmtInt(up) + ' en Productos →</a>' },
            { t: 'Filas omitidas', n: sk, dot: '#dc2626', items: results.skipped.slice(0, 6).map(function (s) { return '<li><span>Fila ' + s.row + '</span><span title="' + esc(s.reason) + '">' + esc(s.reason) + '</span></li>'; }), foot: sk ? '<button type="button" class="io-btn io-btn--sm" data-skipped-dl>Descargar errores (.csv)</button>' : '' }
        ];
        $('[data-res-cols]').innerHTML = cols.map(function (c) {
            return '<section class="io-card"><div class="io-res__head"><span><span class="io-dot" style="background:' + c.dot + '"></span>' + c.t + '</span><b>' + fmtInt(c.n) + '</b></div>' +
                '<ul>' + (c.items.join('') || '<li><span style="color:#6b7280;font-weight:400">Ninguno</span><span></span></li>') + '</ul>' +
                (c.foot ? '<div class="io-res__foot">' + c.foot + '</div>' : '') + '</section>';
        }).join('');
        var dl = $('[data-skipped-dl]');
        if (dl) dl.addEventListener('click', downloadSkipped);
        state.uuid = null;
        startUndo();
        status('Importación terminada: ' + cr + ' creados, ' + up + ' actualizados, ' + sk + ' omitidos.', 'ok');
        renderRun();
    }
    function downloadSkipped() {
        var q = function (v) { v = String(v == null ? '' : v); return /[",\n;]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
        var lines = ['Fila,SKU,Error'].concat(state.results.skipped.map(function (s) { return [s.row, s.sku || '', s.reason].map(q).join(','); }));
        var url = URL.createObjectURL(new Blob(['﻿' + lines.join('\n')], { type: 'text/csv;charset=utf-8' }));
        var a = document.createElement('a'); a.href = url; a.download = 'errores-importacion-productos.csv';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
        status('Descargando «errores-importacion-productos.csv»: ' + state.results.skipped.length + ' filas con el motivo en la columna «Error»…', 'ok', { timeout: 5000 });
    }

    // ── deshacer (15 min) ───────────────────────────────────────
    var undoTimer = null;
    function startUndo() {
        var box = $('[data-undo]');
        if (!state.undo || !state.undo.url) { box.hidden = true; return; }
        var until = new Date(state.undo.until).getTime();
        var span = Math.max(1, until - Date.now());
        var tick = function () {
            var leftMs = Math.max(0, until - Date.now());
            var left = Math.floor(leftMs / 1000);
            $('[data-undo-left]').textContent = Math.floor(left / 60) + ':' + ('0' + (left % 60)).slice(-2);
            $('[data-undo-bar]').style.width = Math.round(leftMs * 100 / span) + '%';
            if (left <= 0) { clearInterval(undoTimer); box.hidden = true; state.undo = null; }
        };
        box.hidden = false;
        tick();
        clearInterval(undoTimer);
        undoTimer = setInterval(tick, 1000);
    }
    $('[data-undo-run]').addEventListener('click', function () {
        if (!state.undo) return;
        var r = state.results || { created: [], updated: [] };
        confirmBox({ title: '¿Deshacer la importación?', message: 'Se eliminarán los ' + r.created.length + ' productos creados (si nadie los usa ni los modificó) y los ' + r.updated.length + ' actualizados volverán a sus valores anteriores. Las imágenes y categorías adicionales de los actualizados no se revierten. Esta acción no se puede revertir.', confirmLabel: 'Deshacer importación', cancelLabel: 'Conservar', danger: true })
            .then(function (ok) {
                if (!ok) return;
                var btn = $('[data-undo-run]'), lbl = btn.querySelector('span');
                btn.disabled = true; lbl.textContent = 'Deshaciendo…';
                http(state.undo.url, { method: 'POST', body: {} }).then(function (res) {
                    btn.disabled = false; lbl.textContent = 'Deshacer importación';
                    if (!res.ok) { status(firstError(res), 'error'); return; }
                    clearInterval(undoTimer);
                    state.undo = null;
                    state.phase = 'undone';
                    var d = res.data;
                    $('[data-undone-text]').textContent = d.message || 'La importación se revirtió.';
                    var list = $('[data-undone-list]');
                    list.innerHTML = (d.skipped || []).map(function (s) { return '<li>' + esc(s.sku || ('#' + s.id)) + (s.name ? ' · ' + esc(s.name) : '') + ': ' + esc(s.reason) + '</li>'; }).join('');
                    list.hidden = !(d.skipped && d.skipped.length);
                    status(d.message, 'ok', { timeout: 10000 });
                    renderRun();
                });
            });
    });
    $$('[data-new-import]').forEach(function (b) { b.addEventListener('click', function () { window.location.reload(); }); });

    // ── cancelar / atrás ────────────────────────────────────────
    function discardServer() {
        if (state.uuid) http(route('discard'), { method: 'DELETE' });
        state.uuid = null;
    }
    function cancel() {
        if (busy()) return;
        if (!state.uuid || finished()) { window.location.href = cfg.listUrl; return; }
        confirmBox({ title: '¿Cancelar la importación?', message: 'Se descartarán el archivo, el mapeo de columnas y tus correcciones. Todavía no se ha importado nada.', confirmLabel: 'Cancelar importación', cancelLabel: 'Seguir importando', danger: true })
            .then(function (ok) { if (ok) { discardServer(); window.location.href = cfg.listUrl; } });
    }
    document.addEventListener('sap:action', function (e) {
        if (!e.detail) return;
        if (e.detail.id === 'import-cancel') cancel();
        if (e.detail.id === 'back') {
            // Atrás regresa al paso anterior; en el paso 1 (o al terminar) sale al listado.
            if (busy()) { e.preventDefault(); return; }
            if (state.step > 1 && !finished()) { e.preventDefault(); go(state.step - 1); return; }
            if (state.uuid && !finished()) { e.preventDefault(); cancel(); }
        }
    });
    // Esc lo convierte el shell en la acción import-cancel (atajo del botón).
    window.addEventListener('beforeunload', function (e) {
        if (busy()) { e.preventDefault(); e.returnValue = ''; }
    });

    syncModes();
    go(1, true);
    status('Paso 1 de 4: Archivo', 'info');

    // ── Descargar productos con filtro personalizado (para «Crear y actualizar») ──────────────
    // Arma ?cf[brand_id]=…&cf[category_id]=…&cf[supplier_id]=…&cf[price]=a-b&vacios=… y pide al exportador
    // un Excel re-subible con todas las columnas que lee la importación (Proveedor principal y SKU de proveedor incluidos).
    var DLF_KEY = 'sap.import.dlfilter';
    function openDownloadFilter() {
        var df = cfg.downloadFilter;
        var saved = {};
        try { saved = JSON.parse(localStorage.getItem(DLF_KEY) || '{}') || {}; } catch (e) { saved = {}; }
        var st = {
            brand_id: saved.brand_id || [], category_id: saved.category_id || [], supplier_id: saved.supplier_id || [],
            pmin: saved.pmin || '', pmax: saved.pmax || '', p0: !!saved.p0, active: saved.active || '', empty: saved.empty || []
        };
        var LBL = { brand_id: 'Marca', category_id: 'Categoría', supplier_id: 'Proveedor' };
        // Mismo marcado que el campo estándar con lupa (SAP.f4.enhanceSelect): .sap-f4s > button.sap-f4s__disp.
        var lupa = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.3-4.3"></path></svg>';
        var wrap = document.createElement('div');
        wrap.className = 'io-dlf';
        wrap.innerHTML =
            ['brand_id', 'category_id', 'supplier_id'].map(function (k) {
                return '<div class="io-dlf__row"><span class="io-dlf__l">' + LBL[k] + ' <small>(una o varias)</small></span>' +
                    '<span class="sap-f4s"><button type="button" class="io-dlf__in sap-f4s__disp" data-dlf-multi="' + k + '" aria-haspopup="dialog" aria-label="' + LBL[k] + ': F4 o Enter abre la ayuda de valores (varias)">' +
                    '<span class="sap-f4s__txt"></span><span class="sap-f4s__lupa">' + lupa + '</span></button></span></div>';
            }).join('') +
            '<div class="io-dlf__row"><span class="io-dlf__l">Precio</span><span class="io-dlf__pr">' +
                '<input class="io-dlf__in" data-dlf-pmin inputmode="decimal" placeholder="Desde"> <span>a</span> <input class="io-dlf__in" data-dlf-pmax inputmode="decimal" placeholder="Hasta">' +
                '<label class="io-dlf__ck"><input type="checkbox" data-dlf-p0> Solo precio en 0</label></span></div>' +
            '<div class="io-dlf__row"><span class="io-dlf__l">Estatus</span><select class="io-dlf__in" data-dlf-active><option value="">Activos e inactivos</option><option value="1">Solo activos</option><option value="0">Solo inactivos</option></select></div>' +
            '<div class="io-dlf__row is-top"><span class="io-dlf__l">Con algún campo vacío o en 0 <small>(cualquiera de los marcados)</small></span><span class="io-dlf__grid">' +
                Object.keys(df.empty).map(function (k) { return '<label class="io-dlf__ck"><input type="checkbox" data-dlf-empty="' + k + '"> ' + esc(df.empty[k]) + '</label>'; }).join('') +
            '</span></div>' +
            '<p class="io-dlf__count" data-dlf-count>Contando…</p>' +
            '<p class="io-dlf__hint">El archivo trae SKU interno y todos los campos que se pueden importar. Cambia o rellena las celdas, agrega filas con SKU nuevo para crear productos y súbelo aquí en modo «Crear y actualizar». Celda vacía = no se cambia.</p>';
        var $w = function (sel) { return wrap.querySelector(sel); };
        function optRows(k) { return (df.options[k] || []).map(function (o) { return { id: String(o.value), label: o.label }; }); }
        function paint(k) {
            var b = $w('[data-dlf-multi="' + k + '"]'), t = b.querySelector('.sap-f4s__txt');
            var rows = optRows(k), names = st[k].map(function (v) { var o = rows.find(function (x) { return x.id === v; }); return o ? o.label : v; });
            t.textContent = !names.length ? '(todas)' : (names.length > 2 ? names.slice(0, 2).join(', ') + ' y ' + (names.length - 2) + ' más' : names.join(', '));
            t.classList.toggle('is-ph', !names.length);
        }
        ['brand_id', 'category_id', 'supplier_id'].forEach(function (k) {
            var b = $w('[data-dlf-multi="' + k + '"]');
            var openIt = function () {
                SAP.f4.open({
                    title: 'Seleccionar ' + LBL[k].toLowerCase() + ' · varias', multi: true,
                    data: { columns: [{ key: 'label', label: LBL[k] }], rows: optRows(k), meta: { noun: ['valor', 'valores'], placeholder: 'Buscar ' + LBL[k].toLowerCase() + '…' } },
                    selected: st[k].slice(), clearLabel: 'Quitar todas',
                    onClear: function () { st[k] = []; paint(k); recount(); },
                    onSelect: function (rows) { st[k] = (rows || []).map(function (r) { return String(r.id); }); paint(k); recount(); },
                    onClose: function () { try { b.focus(); } catch (e) {} }
                });
            };
            b.addEventListener('click', openIt);
            b.addEventListener('keydown', function (e) { if (e.key === 'F4' || e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); openIt(); } });
            paint(k);
        });
        $w('[data-dlf-pmin]').value = st.pmin; $w('[data-dlf-pmax]').value = st.pmax; $w('[data-dlf-p0]').checked = st.p0;
        $w('[data-dlf-active]').value = st.active;
        st.empty.forEach(function (k) { var c = $w('[data-dlf-empty="' + k + '"]'); if (c) c.checked = true; });
        function readForm() {
            var num = function (v) { v = String(v || '').replace(/[$,\s]/g, ''); return /^\d+(\.\d+)?$/.test(v) ? v : ''; };
            st.pmin = num($w('[data-dlf-pmin]').value); st.pmax = num($w('[data-dlf-pmax]').value);
            st.p0 = $w('[data-dlf-p0]').checked; st.active = $w('[data-dlf-active]').value;
            st.empty = Array.prototype.map.call(wrap.querySelectorAll('[data-dlf-empty]:checked'), function (c) { return c.getAttribute('data-dlf-empty'); });
            $w('[data-dlf-pmin]').disabled = $w('[data-dlf-pmax]').disabled = st.p0;
        }
        function query() {
            readForm();
            var p = new URLSearchParams();
            ['brand_id', 'category_id', 'supplier_id'].forEach(function (k) { if (st[k].length) p.set('cf[' + k + ']', st[k].join(',')); });
            var price = st.p0 ? '0' : (st.pmin && st.pmax ? st.pmin + '-' + st.pmax : (st.pmin ? '>=' + st.pmin : (st.pmax ? '<=' + st.pmax : '')));
            if (price) p.set('cf[price]', price);
            if (st.active !== '') p.set('cf[is_active]', st.active);
            if (st.empty.length) p.set('vacios', st.empty.join(','));
            return p.toString();
        }
        var count = null, seq = 0, timer = null;
        function recount() {
            clearTimeout(timer);
            timer = setTimeout(function () {
                var q = query(), my = ++seq;
                $w('[data-dlf-count]').textContent = 'Contando…';
                fetch(df.routes.count + '?filters=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        if (my !== seq) return;
                        count = q ? (d.counts && d.counts.filtered) : (d.counts && d.counts.all);
                        $w('[data-dlf-count]').innerHTML = '<b>' + Number(count || 0).toLocaleString('es-MX') + '</b> producto' + (count === 1 ? '' : 's') + ' cumplen el filtro' + (q ? '' : ' (sin filtro: todo el catálogo)');
                        if (h.buttons && h.buttons.dl) h.buttons.dl.disabled = !count;
                    })
                    .catch(function () { if (my === seq) $w('[data-dlf-count]').textContent = 'No se pudo contar; puedes descargar igual.'; });
            }, 250);
        }
        wrap.addEventListener('input', recount);
        wrap.addEventListener('change', recount);
        function clearForm() {
            st = { brand_id: [], category_id: [], supplier_id: [], pmin: '', pmax: '', p0: false, active: '', empty: [] };
            ['brand_id', 'category_id', 'supplier_id'].forEach(paint);
            $w('[data-dlf-pmin]').value = $w('[data-dlf-pmax]').value = ''; $w('[data-dlf-p0]').checked = false; $w('[data-dlf-active]').value = '';
            wrap.querySelectorAll('[data-dlf-empty]').forEach(function (c) { c.checked = false; });
            recount();
        }
        function download() {
            var q = query();
            try { localStorage.setItem(DLF_KEY, JSON.stringify(st)); } catch (e) {}
            var body = new FormData();
            body.append('scope', q ? 'filtered' : 'all');
            body.append('format', 'xlsx');
            body.append('filters', q);
            body.append('resubible', '1');
            body.append('filename', 'productos-para-crear-y-actualizar');
            df.columns.forEach(function (c) { body.append('columns[]', c); });
            var btn = h.buttons && h.buttons.dl;
            if (btn) { btn.disabled = true; btn.textContent = 'Generando…'; }
            status('Generando el Excel con ' + Number(count || 0).toLocaleString('es-MX') + ' productos…', 'info');
            fetch(df.routes.export, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) {
                    if (!r.ok) return r.json().catch(function () { return {}; }).then(function (d) { throw new Error(d.message || ('Error ' + r.status)); });
                    var cd = r.headers.get('Content-Disposition') || '';
                    var m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
                    return r.blob().then(function (blob) { return { blob: blob, name: m ? decodeURIComponent(m[1]) : 'productos-para-crear-y-actualizar.xlsx' }; });
                })
                .then(function (f) {
                    var url = URL.createObjectURL(f.blob), a = document.createElement('a');
                    a.href = url; a.download = f.name; document.body.appendChild(a); a.click(); a.remove();
                    setTimeout(function () { URL.revokeObjectURL(url); }, 30000);
                    status('Descargado «' + f.name + '»: rellénalo y súbelo aquí con «Crear y actualizar»', 'ok', { timeout: 8000 });
                    h.close();
                })
                .catch(function (err) {
                    status(err.message || 'No se pudo generar el archivo', 'error');
                    if (btn) { btn.disabled = false; btn.textContent = 'Descargar Excel'; }
                });
        }
        var h = SAP.dialog.open({
            title: 'Descargar productos para crear y actualizar', width: 720, content: wrap,
            buttons: [
                { id: 'clear', label: 'Limpiar filtro', onClick: function () { clearForm(); return false; } },
                { id: 'cancel', label: 'Cancelar' },
                { id: 'dl', label: 'Descargar Excel', primary: true, onClick: function () { download(); return false; } }
            ]
        });
        recount();
    }
})();
