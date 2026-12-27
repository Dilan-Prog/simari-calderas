/*
 * Plantillas de correo v2 — ficha: editor de bloques (paleta, lienzo, propiedades, deshacer / rehacer), pestaña
 * Variables, «Vista previa» y «Enviar prueba». Configuración en #lgxConfig.tpl (EmailTemplatesV2\FichaController).
 * El HTML de cada bloque lo arma siempre el servidor (Blocks::one), así el lienzo y el correo son el mismo.
 */
(function () {
    'use strict';
    var SAP = window.SAP, el = document.getElementById('lgxConfig'), form = document.getElementById('lgxForm');
    if (!SAP || !el || !form) return;
    var C = JSON.parse(el.textContent), T = C.tpl, RO = C.mode === 'ver';
    function $(s, r) { return (r || form).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || form).querySelectorAll(s)); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function status(m, t) { SAP.status(m, t || 'info', { timeout: 9000 }); }
    function post(url, fd) {
        fd.append('_token', $('[name="_token"]').value);
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { if (!r.ok) throw new Error(r.status); return r; });
    }

    var use = T.use, code = T.code, blocks = T.blocks || [], sel = -1, seq = 0;
    var canvas = $('[data-etb-canvas]'), props = $('[data-etb-props]'), pal = $('[data-etb-pal]');
    blocks.forEach(function (b) { b.id = 'k' + (++seq); });

    var ICON = {
        d_cot: 'M6 3h9l4 4v14H6zM9 12h7M9 16h5', d_part: 'M4 5h16v14H4zM4 10h16M4 15h16M14 5v14', d_pago: 'M3 6h18v12H3zM3 10h18M7 15h4',
        d_guia: 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a1.5 1.5 0 1 0 0-3M17 19a1.5 1.5 0 1 0 0-3', d_dir: 'M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11zM12 12a2 2 0 1 0 0-4',
        cols1: 'M5 4h14v16H5z', cols2: 'M4 4h7v16H4zM13 4h7v16h-7z', cols3: 'M3 4h5v16H3zM9.5 4h5v16h-5zM16 4h5v16h-5z', espaciador: 'M5 8h14M5 16h14M12 10.500v3', divisor: 'M4 12h16',
        texto: 'M4 6h16M4 11h16M4 16h10', titulo: 'M6 5v14M18 5v14M6 12h12', imagen: 'M4 5h16v14H4zM7 15l3.5-3.5 3 3 3-2.5 3.5 3', boton: 'M4 9h16v6H4z', imgtexto: 'M4 6h7v12H4zM13 8h7M13 12h7M13 16h5',
        video: 'M4 6h16v12H4zM10 9.500l5 2.5-5 2.500z', social: 'M8 13l8-4M8 15l8 3M12 6.500h.01M6 14h.01M18 18h.01', logo: 'M12 4l7 4v8l-7 4-7-4V8z', menu: 'M4 8h16M4 12h16M4 16h9', footer: 'M4 5h16v6H4zM4 15h16M4 19h10'
    };
    var COLORS = [['#17191c', 'Negro texto'], ['#4b5563', 'Gris texto'], ['#6b7280', 'Gris claro'], ['#ff6213', 'Naranja Equiterm'], ['#c2410c', 'Naranja oscuro'], ['#0b4f9c', 'Azul'], ['#15803d', 'Verde'], ['#b91c1c', 'Rojo'], ['#ffffff', 'Blanco'], ['#f7f8fa', 'Gris fondo'], ['#fff4ec', 'Naranja fondo'], ['#e8eaed', 'Gris línea']];
    // Propiedad → [etiqueta, control, pista]
    var FIELD = {
        texto: ['Texto', 'area', 'Clic en una variable de abajo para agregarla'], c1: ['Columna 1', 'area'], c2: ['Columna 2', 'area'], c3: ['Columna 3', 'area'],
        url: ['Enlace', 'text', 'https://… o una variable'], img: ['Imagen de portada', 'image'], facebook: ['Facebook', 'text', 'https://…'], instagram: ['Instagram', 'text', 'https://…'], linkedin: ['LinkedIn', 'text', 'https://…'],
        tamano: ['Tamaño (px)', 'num'], color: ['Color del texto', 'color'], btnBg: ['Color del botón', 'color'], align: ['Alineación', 'align'], bold: ['Negritas', 'bool'],
        ancho: ['Ancho (%)', 'num'], alto: ['Alto (px)', 'num'], grosor: ['Grosor (px)', 'num'], radio: ['Esquinas (px)', 'num'], bg: ['Fondo del bloque', 'color'], padding: ['Espacio interior (px)', 'num']
    };
    var ORDER = Object.keys(FIELD);

    // ── Historia ──────────────────────────────────────────────────────────
    var past = [], next = [], lastKey = null;
    function snap(key) { // key: escribir seguido en el mismo campo es un solo paso
        if (key && key === lastKey) return;
        past.push(JSON.stringify(blocks)); if (past.length > 100) past.shift();
        next = []; lastKey = key || null; paintHistory();
    }
    function travel(from, to) {
        if (!from.length) return;
        to.push(JSON.stringify(blocks)); blocks = JSON.parse(from.pop()); lastKey = null;
        sel = Math.min(sel, blocks.length - 1);
        paintHistory(); changed(); drawProps();
    }
    function paintHistory() { if (SAP.actions && !RO) { SAP.actions.setEnabled('undo', past.length > 0); SAP.actions.setEnabled('redo', next.length > 0); } }
    function changed() { if (SAP.dirty) SAP.dirty.set(true); sync(); draw(); }
    function sync() { if (!RO) { $('[data-etb-note]').hidden = code; $('[name="blocks_json"]').value = JSON.stringify(blocks); $('[name="mode"]').value = code ? 'code' : 'blocks'; } drawVars(); }

    // ── Lienzo ────────────────────────────────────────────────────────────
    var cache = {}, timer = null, ticket = 0;
    function keyOf(b) { return use + JSON.stringify([b.tipo, b.props]); }
    function draw() {
        if (code) return;
        $('[data-etb-count]').textContent = blocks.length + (blocks.length === 1 ? ' bloque' : ' bloques') + (RO ? '' : ' · clic en un bloque para editarlo');
        var old = {};
        $$('.etb-blk', canvas).forEach(function (d) { old[d.getAttribute('data-id')] = d; });
        blocks.forEach(function (b, i) {
            var d = old[b.id];
            if (!d) {
                d = document.createElement('div'); d.className = 'etb-blk'; d.setAttribute('data-id', b.id);
                d.innerHTML = '<div class="etb-blk__h"></div>';
                if (!RO) { d.tabIndex = 0; d.draggable = true; d.setAttribute('role', 'button'); }
            }
            delete old[b.id];
            if (canvas.children[i] !== d) canvas.insertBefore(d, canvas.children[i] || null);
            var name = T.types[b.tipo] ? T.types[b.tipo][0] : b.tipo, on = i === sel && !RO;
            if (!RO) { d.setAttribute('aria-label', 'Bloque ' + (i + 1) + ': ' + name); d.setAttribute('aria-pressed', on ? 'true' : 'false'); }
            d.classList.toggle('is-on', on);
            var tag = $('.etb-blk__tag', d);
            if (on && !tag) { tag = document.createElement('span'); tag.className = 'etb-blk__tag'; tag.textContent = name; d.insertBefore(tag, d.firstChild); }
            if (!on && tag) tag.remove();
            var h = $('.etb-blk__h', d), k = keyOf(b);
            h.setAttribute('data-empty', name + (/^d_/.test(b.tipo) ? ': no aplica en este uso, no saldrá en el correo' : ': falta la imagen o el enlace, no saldrá en el correo'));
            if (cache[k] !== undefined && h.getAttribute('data-k') !== k) {
                h.innerHTML = cache[k] ? '<table role="presentation" cellpadding="0" cellspacing="0">' + cache[k] + '</table>' : '';
                h.setAttribute('data-k', k);
            }
        });
        Object.keys(old).forEach(function (id) { old[id].remove(); });
        if (blocks.some(function (b) { return cache[keyOf(b)] === undefined; })) { clearTimeout(timer); timer = setTimeout(load, 150); }
    }
    function load() {
        var need = blocks.filter(function (b) { return cache[keyOf(b)] === undefined; }).map(function (b) { return { k: keyOf(b), b: { tipo: b.tipo, props: b.props } }; });
        if (!need.length) return;
        var mine = ++ticket;
        SAP.fetchJson(T.blocksUrl, { method: 'POST', body: { purpose: use, blocks: need.map(function (n) { return n.b; }) } }).then(function (r) {
            if (!r.ok) { status('No se pudo dibujar el correo.', 'bad'); return; }
            need.forEach(function (n, i) { cache[n.k] = (r.data.rows || [])[i] || ''; });
            if (mine === ticket) draw();
        }, function () { status('No se pudo dibujar el correo: revisa tu conexión.', 'bad'); });
    }
    function select(i) { sel = i; lastKey = null; draw(); drawProps(); }

    // ── Paleta y propiedades ──────────────────────────────────────────────
    function drawPal() {
        if (!pal) return;
        var p = T.uses[use].palette;
        pal.innerHTML = '<h3>Bloques</h3>' + Object.keys(p).map(function (g) {
            return '<h4>' + esc(g) + '</h4><div class="etb-pal__g">' + p[g].map(function (t) {
                return '<button type="button" data-add="' + t + '" title="Agregar ' + esc(T.types[t][0]) + '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + ICON[t] + '"/></svg>' + esc(T.types[t][0]) + '</button>';
            }).join('') + '</div>';
        }).join('');
    }
    function control(k, v) {
        var f = FIELD[k], b = blocks[sel], id = 'etp-' + k, kind = f[1], label = f[0], hint = f[2] || '';
        if (k === 'url' && /^(imagen|logo|imgtexto)$/.test(b.tipo)) { kind = 'image'; label = 'Imagen'; hint = b.tipo === 'logo' ? 'Vacío: el logo de Equiterm' : ''; }
        if (k === 'texto') { if (/^(imagen|logo)$/.test(b.tipo)) { kind = 'text'; label = 'Texto alternativo'; hint = ''; } if (/^d_/.test(b.tipo)) { kind = 'text'; label = 'Título del bloque'; hint = ''; } if (b.tipo === 'boton' || b.tipo === 'video') kind = 'text'; }
        if (k === 'color' && b.tipo === 'divisor') label = 'Color de la línea';
        var list = null, h;
        if (kind === 'color') { list = COLORS.slice(); if (!list.some(function (c) { return c[0] === v; })) list.push([v, 'Otro (' + v + ')']); }
        if (kind === 'align') list = [['left', 'Izquierda'], ['center', 'Centro'], ['right', 'Derecha']];
        if (kind === 'bool') { list = [['1', 'Sí'], ['', 'No']]; v = v ? '1' : ''; }
        if (list) h = '<select class="pyf-in" data-f4 data-f4-block id="' + id + '" data-p="' + k + '" aria-label="' + label + '" data-f4-title="' + label + '">' + list.map(function (o) { return '<option value="' + o[0] + '"' + (o[0] === v ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>';
        else if (kind === 'area') h = '<textarea class="pyf-in pyf-in--area" rows="' + (k === 'texto' ? 4 : 3) + '" id="' + id + '" data-p="' + k + '">' + esc(v) + '</textarea>';
        else h = '<span class="etb-f__row"><input class="pyf-in" type="text"' + (kind === 'num' ? ' inputmode="numeric"' : '') + ' id="' + id + '" data-p="' + k + '" value="' + esc(v) + '" autocomplete="off">' + (kind === 'image' ? '<button type="button" class="lgx-btn" data-gal="' + id + '">Galería</button>' : '') + '</span>';
        return '<div class="etb-f"><label class="etb-f__l" for="' + id + '">' + label + '</label>' + h + (hint ? '<span class="etb-f__h">' + hint + '</span>' : '') + '</div>';
    }
    function drawProps() {
        if (!props) return;
        var b = blocks[sel];
        if (!b) { props.innerHTML = '<h3>Propiedades</h3><p class="etb-f__h">Elige un bloque del correo o agrega uno de la izquierda.</p>'; return; }
        props.innerHTML = '<h3>Propiedades · ' + esc(T.types[b.tipo][0]) + '</h3><div class="etb-acts"><button type="button" data-act="up"' + (sel === 0 ? ' disabled' : '') + '>Subir</button><button type="button" data-act="down"' + (sel === blocks.length - 1 ? ' disabled' : '') + '>Bajar</button><button type="button" data-act="dup">Duplicar</button><button type="button" class="is-bad" data-act="del">Eliminar</button></div>' +
            ORDER.filter(function (k) { return b.props[k] !== undefined; }).map(function (k) { return control(k, b.props[k]); }).join('') +
            '<div class="etb-vars"><h3>Variables</h3><span class="etb-f__h">Clic para agregarla al bloque seleccionado</span>' + T.uses[use].vars.map(function (v) { return '<button type="button" data-var="{{' + v[0] + '}}">+ ' + esc(v[1]) + '<code>{{' + v[0] + '}}</code></button>'; }).join('') + '</div>';
    }
    function setProp(k, raw) {
        var b = blocks[sel];
        if (!b) return;
        var def = T.types[b.tipo][2][k], v = raw;
        if (typeof def === 'boolean') v = raw === '1';
        if (typeof def === 'number') { v = parseInt(raw, 10); if (isNaN(v)) return; }
        if (b.props[k] === v) return;
        snap(b.id + k); b.props[k] = v; changed();
    }

    // ── Pestaña Variables ─────────────────────────────────────────────────
    function drawVars() {
        var txt = $('[name="subject"]') || $('#fld-subject');
        var all = (txt ? txt.value : '') + ' ' + (code ? $('#fld-html_body').value : JSON.stringify(blocks));
        $('[data-vars-use]').textContent = T.uses[use].name;
        $('[data-vars-body]').innerHTML = T.uses[use].vars.map(function (v) {
            var on = all.indexOf('{{' + v[0] + '}}') >= 0;
            return '<tr><td><b>' + esc(v[1]) + '</b></td><td class="pyf-mono">{{' + v[0] + '}}</td><td>' + esc(v[2]) + '</td><td>' + esc(v[3]) + '</td><td><span class="pv-pill pv-pill--' + (on ? 'ok">Sí' : 'neu">No') + '</span></td></tr>';
        }).join('');
        var s = txt ? txt.value : '', full = T.uses[use].vars.reduce(function (t, v) { return t.split('{{' + v[0] + '}}').join(v[2]); }, s);
        $('[data-etb-subj]').textContent = s || '(sin asunto)';
        var h = $('.pyf-fld[data-fid="subject"] .pyf-fld__hint'); if (h) h.textContent = 'Así se verá: ' + (full || '—');
        if (SAP.tabs && SAP.tabs.setCount) SAP.tabs.setCount('vars', T.uses[use].vars.length);
    }

    // ── Código HTML ───────────────────────────────────────────────────────
    var codeTimer = null;
    function draft() {
        var fd = new FormData();
        fd.append('purpose', use); fd.append('subject', ($('#fld-subject') || {}).value || ''); fd.append('mode', code ? 'code' : 'blocks');
        fd.append('blocks_json', JSON.stringify(blocks)); fd.append('html_body', $('#fld-html_body').value);
        return fd;
    }
    function html() { return (RO ? fetch(T.previewUrl, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r; }) : post(T.previewUrl, draft())).then(function (r) { return r.text(); }); }
    function drawCode() { if (code) html().then(function (h) { $('[data-etb-codeview]').srcdoc = h; }, function () {}); }

    // ── Eventos ───────────────────────────────────────────────────────────
    if (!RO) {
        form.addEventListener('click', function (e) {
            var a = e.target.closest('[data-add]');
            if (a) {
                var t = a.getAttribute('data-add');
                snap();
                blocks.splice(sel < 0 ? blocks.length : sel + 1, 0, { id: 'k' + (++seq), tipo: t, props: JSON.parse(JSON.stringify(T.types[t][2])) });
                sel = sel < 0 ? blocks.length - 1 : sel + 1;
                changed(); drawProps(); canvas.children[sel].scrollIntoView({ block: 'nearest' });
                return;
            }
            var act = e.target.closest('[data-act]');
            if (act) {
                var id = act.getAttribute('data-act'), b = blocks[sel];
                snap();
                if (id === 'del') { blocks.splice(sel, 1); sel = Math.min(sel, blocks.length - 1); }
                if (id === 'dup') { blocks.splice(sel + 1, 0, { id: 'k' + (++seq), tipo: b.tipo, props: JSON.parse(JSON.stringify(b.props)) }); sel++; }
                if (id === 'up' || id === 'down') { var to = sel + (id === 'up' ? -1 : 1); blocks.splice(sel, 1); blocks.splice(to, 0, b); sel = to; }
                changed(); drawProps();
                var again = $('[data-act="' + id + '"]', props); if (again && !again.disabled) again.focus();
                return;
            }
            var va = e.target.closest('[data-var]');
            if (va) {
                var code2 = va.getAttribute('data-var'), isUrl = /url\}\}$/.test(code2);
                var i = isUrl && $('[data-p="url"]', props) && blocks[sel].tipo === 'boton' ? $('[data-p="url"]', props) : $('[data-p="texto"],[data-p="c1"]', props);
                if (!i) { status('Este bloque no lleva texto: elige un texto, un título o un botón.', 'warn'); return; }
                if (isUrl && i.getAttribute('data-p') === 'url') i.value = code2; else i.setRangeText(code2, i.selectionStart, i.selectionEnd, 'end');
                lastKey = null; setProp(i.getAttribute('data-p'), i.value); i.focus();
                return;
            }
            var g = e.target.closest('[data-gal]');
            if (g && window.openImagePicker) { window.openImagePicker(g.getAttribute('data-gal')); return; }
            if (e.target.closest('[data-to-blocks]')) {
                SAP.confirm({ title: '¿Pasar a bloques?', message: 'Se cambia el código por el diseño básico de este uso, para editarlo con bloques. Nada se guarda hasta que presiones «Guardar».', confirmLabel: 'Pasar a bloques' }).then(function (ok) { if (ok) starter(''); });
                return;
            }
            var d = e.target.closest('.etb-blk');
            if (d) select(blocks.findIndex(function (x) { return x.id === d.getAttribute('data-id'); }));
        });
        props.addEventListener('input', function (e) { var k = e.target.getAttribute('data-p'); if (k) setProp(k, e.target.value); });
        props.addEventListener('change', function (e) { var k = e.target.getAttribute('data-p'); if (k) setProp(k, e.target.value); });
        canvas.addEventListener('keydown', function (e) {
            var d = e.target.closest('.etb-blk');
            if (d && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); d.click(); }
        });
        // Arrastrar para reordenar
        var drag = -1;
        canvas.addEventListener('dragstart', function (e) { var d = e.target.closest('.etb-blk'); if (!d) return; drag = $$('.etb-blk', canvas).indexOf(d); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); });
        canvas.addEventListener('dragover', function (e) { if (drag < 0) return; e.preventDefault(); var d = e.target.closest('.etb-blk'); $$('.is-over', canvas).forEach(function (x) { if (x !== d) x.classList.remove('is-over'); }); if (d) d.classList.add('is-over'); });
        canvas.addEventListener('drop', function (e) {
            e.preventDefault();
            var to = $$('.etb-blk', canvas).indexOf(e.target.closest('.etb-blk'));
            if (drag >= 0 && to >= 0 && to !== drag) { snap(); var b = blocks.splice(drag, 1)[0]; to = to > drag ? to - 1 : to; blocks.splice(to, 0, b); sel = to; changed(); drawProps(); }
        });
        canvas.addEventListener('dragend', function () { drag = -1; $$('.is-over', canvas).forEach(function (x) { x.classList.remove('is-over'); }); });

        $('[name="subject"]').addEventListener('input', drawVars);
        $('#fld-html_body').addEventListener('input', function () { clearTimeout(codeTimer); codeTimer = setTimeout(function () { drawVars(); drawCode(); }, 500); });
        var touched = false, base = $('[data-tpl-base]');
        form.addEventListener('input', function (e) { if (e.target.closest('.etb')) touched = true; });
        $('[name="purpose"]').addEventListener('change', function () {
            use = this.value; drawPal(); drawProps();
            if (base) { $$('option', base).forEach(function (o) { o.hidden = o.value !== '' && o.getAttribute('data-use') !== use; }); base.value = ''; }
            if (C.mode === 'crear' && !touched && !past.length) starter(''); else { sync(); draw(); drawCode(); }
        });
        if (base) base.addEventListener('change', function () { starter(base.value); });
        window.addEventListener('keydown', function (e) {
            if (!(e.ctrlKey || e.metaKey) || code || !/^[zy]$/i.test(e.key) || $('[data-sap-tab-panel="design"]').hidden || document.querySelector('.sap-backdrop')) return;
            if (/^(INPUT|TEXTAREA)$/.test(e.target.tagName) && !e.target.hasAttribute('data-p')) return;
            e.preventDefault();
            if (e.key.toLowerCase() === 'y' || e.shiftKey) travel(next, past); else travel(past, next);
        }, true);
    }
    function starter(from) {
        SAP.fetchJson(T.starterUrl + '?purpose=' + encodeURIComponent(use) + '&from=' + encodeURIComponent(from)).then(function (r) {
            if (!r.ok) { status('No se pudo cargar el diseño.', 'bad'); return; }
            if (!code && blocks.length) snap();
            blocks = r.data.blocks.map(function (b) { b.id = 'k' + (++seq); return b; });
            code = false;
            $('[data-etb-code]').hidden = true; $('[data-etb]').hidden = false; $('[data-to-blocks]').hidden = true;
            var s = $('[name="subject"]'); if (from && r.data.subject && !s.value.trim()) s.value = r.data.subject;
            pick(); changed(); drawProps();
        });
    }
    function pick() { sel = blocks.findIndex(function (b) { return b.tipo === 'titulo'; }); if (sel < 0) sel = blocks.length ? 0 : -1; }

    form.addEventListener('click', function (e) {
        var z = e.target.closest('[data-etb-size]');
        if (z) {
            $$('[data-etb-size]').forEach(function (b) { b.setAttribute('aria-pressed', b === z ? 'true' : 'false'); });
            $('[data-etb-paper]').classList.toggle('is-mob', z.getAttribute('data-etb-size') === 'mob');
        }
        var t = e.target.closest('[data-tpl-test]');
        if (!t) return;
        var fld = $('.pyf-fld[data-fid="to"]'), msg = $('.pyf-fld__msg', fld);
        t.disabled = true;
        SAP.fetchJson(T.testUrl, { method: 'POST', body: { to: $('[name="to"]').value.trim(), 'with': $('[name="with"]').value } }).then(function (r) {
            t.disabled = false;
            var d = r.data || {}, m = d.errors ? d.errors[Object.keys(d.errors)[0]][0] : d.message;
            fld.classList.toggle('is-err', !r.ok); msg.hidden = r.ok; msg.textContent = r.ok ? '' : m;
            status(m || (r.ok ? 'Prueba enviada.' : 'No se pudo enviar la prueba.'), r.ok ? 'ok' : 'bad');
        }, function () { t.disabled = false; status('No se pudo enviar la prueba: revisa tu conexión.', 'bad'); });
    });
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        if (id === 'undo') { e.preventDefault(); travel(past, next); }
        if (id === 'redo') { e.preventDefault(); travel(next, past); }
        if (id !== 'mail-preview') return;
        e.preventDefault();
        html().then(function (h) {
            var f = document.createElement('iframe');
            f.className = 'etl-view'; f.title = 'Vista previa del correo'; f.setAttribute('sandbox', ''); f.srcdoc = h;
            SAP.dialog.open({ title: 'Vista previa · ' + C.label, content: f, width: 720, hint: 'Datos de ejemplo', buttons: [{ id: 'close', label: 'Cerrar' }] });
        }, function () { status('No se pudo armar la vista previa.', 'bad'); });
    });

    if (!RO) pick();
    drawPal(); sync(); draw(); drawProps(); drawCode(); paintHistory();
})();
