/*
 * Capa SAP — fechas: formato único DD/MM/AAAA y selector de fecha propio (calendario SAP).
 * Diseño: OrdenCompra-crear.dc.html («Fecha requerida» y «Calendario genérico») y PedidoVer.dc.html.
 *
 * 1) Mostrar (SAP.date):
 *      SAP.date.format('2026-12-30')            → '30/12/2026'
 *      SAP.date.format('2026-12-30 14:30:00')   → '30/12/2026 14:30'   (también ISO con «T»)
 *      SAP.date.format(x, {time:false})         → solo la fecha
 *      SAP.date.parse('30/12/2026')             → {iso:'2026-12-30', err:''} · err: 'empty' | 'fmt' | 'nx'
 *    En el servidor: App\Support\SapDate::d() / ::dt() o @sapDate(...) / @sapDateTime(...) en Blade.
 *
 * 2) Campos de fecha. Se ve DD/MM/AAAA, se guarda aaaa-mm-dd en el hidden (los controladores no cambian).
 *    Marcado propio (componente <x-sap.date> o el partial de Cotizaciones):
 *      <span class="sap-dp" data-sap-dp data-name="valid_until" data-title="Vigencia" [data-required="1"]
 *            [data-min="aaaa-mm-dd|today"] [data-max="…"] [data-min-today="1"]>
 *        <input type="text" class="sap-dp__display" data-dp-display>          ← editable (readonly = solo calendario)
 *        <button type="button" class="sap-dp__btn" data-dp-open></button>
 *        <input type="hidden" name="valid_until" data-dp-value>
 *      </span>
 *    Conversión automática: todo input[data-sap-date] y, si la página lo pide (<x-sap.page :sap-dates="true">,
 *    meta sap-dates), todo input[type=date]. El input original se vuelve el hidden (mismo name, id, value
 *    y listeners; .value acepta y devuelve aaaa-mm-dd). Fuera: data-no-sap-date (en el input o un ancestro).
 *    Escribir: DD/MM/AAAA (también D/M/AAAA, DD-MM-AAAA, DDMMAAAA). Al salir del campo o con Enter se valida
 *    formato y fecha real; el error sale debajo (role=alert) y el hidden queda vacío. F4 o Alt+↓ abren el
 *    calendario. Al cambiar: 'change' en el hidden (burbujea) y 'sap:date-change' {value, name} en el contenedor.
 *    SAP.date.check(raíz) → primer campo con error (y lo marca) o null; un <form> con errores no se envía.
 *
 * 3) Calendario: SAP.datepicker.open({title, sub, value, min, max, minToday, today, onSelect(iso|''), onClose,
 *    quick, extraQuick}) — semana desde el lunes, «Hoy» resaltado, «‹ ›» mes y «« »» año (RePág/AvPág,
 *    Mayús = año), pie con «Hoy» y «Borrar», Esc cierra. Clic en un día elige.
 *
 * API previa intacta: SAP.datepicker.open/set/get/format/setDisabled/today/isIso/add/openField.
 * ES5, sin build.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.datepicker && SAP.datepicker.v2) return;

    var ML = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    var CAL_ICON = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z"/></svg>';

    function isIso(s) { return /^\d{4}-\d{2}-\d{2}$/.test(String(s || '')); }
    function d(iso) { var p = String(iso).split('-').map(Number); return new Date(Date.UTC(p[0], p[1] - 1, p[2])); }
    function iso(dt) { return dt.toISOString().slice(0, 10); }
    function add(s, n) { return iso(new Date(d(s).getTime() + n * 864e5)); }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function localToday() { var n = new Date(); return n.getFullYear() + '-' + pad(n.getMonth() + 1) + '-' + pad(n.getDate()); }
    function today() { return (window.SAP_TODAY && isIso(window.SAP_TODAY)) ? window.SAP_TODAY : localToday(); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    /** '2026-12-30' → '30/12/2026'; '2026-12-30 14:30[:00]' o con «T» → '30/12/2026 14:30'. Otro texto: igual. */
    function format(v, o) {
        if (v == null || v === '') return '';
        if (v instanceof Date) {
            if (isNaN(v.getTime())) return '';
            var s = v.getFullYear() + '-' + pad(v.getMonth() + 1) + '-' + pad(v.getDate());
            return (o && o.time) ? format(s + ' ' + pad(v.getHours()) + ':' + pad(v.getMinutes()), o) : format(s, o);
        }
        var m = String(v).trim().match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
        if (!m) return String(v);
        var out = m[3] + '/' + m[2] + '/' + m[1];
        if (m[4] && !(o && o.time === false)) {
            // Con zona (…Z o ±hh:mm) se muestra la hora local del navegador.
            if (/(?:Z|[+-]\d{2}:?\d{2})$/.test(String(v).trim())) {
                var dt = new Date(String(v).trim());
                if (!isNaN(dt.getTime())) return pad(dt.getDate()) + '/' + pad(dt.getMonth() + 1) + '/' + dt.getFullYear() + ' ' + pad(dt.getHours()) + ':' + pad(dt.getMinutes());
            }
            out += ' ' + m[4] + ':' + m[5];
        }
        return out;
    }
    function fmt(s) { return isIso(s) ? format(s) : ''; }

    /** Texto del usuario → {iso, err}. Acepta DD/MM/AAAA, D/M/AAAA, DD-MM-AAAA, DD.MM.AAAA y DDMMAAAA. */
    function parse(t) {
        var x = String(t == null ? '' : t).trim();
        if (!x) return { iso: '', err: 'empty' };
        if (isIso(x)) x = x.slice(8) + '/' + x.slice(5, 7) + '/' + x.slice(0, 4);
        var m = x.match(/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/) || x.match(/^(\d{2})(\d{2})(\d{4})$/);
        if (!m) return { iso: '', err: 'fmt' };
        var D = +m[1], M = +m[2], Y = +m[3];
        var dt = new Date(Date.UTC(Y, M - 1, D));
        if (M < 1 || M > 12 || D < 1 || dt.getUTCMonth() !== M - 1 || dt.getUTCDate() !== D || Y < 1900 || Y > 2999) return { iso: '', err: 'nx' };
        return { iso: iso(dt), err: '' };
    }

    var current = null; // calendario abierto

    (function injectCss() {
        if (document.getElementById('sap-dp-css')) document.getElementById('sap-dp-css').remove();
        var css =
            '.sap-dp{position:relative;display:flex;align-items:center;min-width:0;width:100%}' +
            '.sap-dp__display{width:100%;box-sizing:border-box;height:24px;border:1px solid #c9cdd3;border-radius:3px;padding:0 28px 0 7px;font:400 12.5px Inter,sans-serif;color:#17191c;background:#fff;text-overflow:ellipsis;font-variant-numeric:tabular-nums}' +
            '.sap-dp__display[readonly]{cursor:pointer}' +
            '.sap-dp__display:focus{outline:none;border-color:#f97316;box-shadow:0 0 0 2px rgba(249,115,22,.18)}' +
            '.sap-dp__display[aria-invalid="true"]{border-color:#b91c1c}' +
            '.sap-dp__btn{position:absolute;right:1px;top:1px;bottom:1px;width:24px;border:0;border-left:1px solid #e6e8eb;background:#f8f9fa;color:#4b5563;border-radius:0 3px 3px 0;display:flex;align-items:center;justify-content:center;cursor:pointer;padding:0}' +
            '.sap-dp__btn:hover{color:#c2410c;background:#fff4ec}' +
            '.sap-dp--disabled .sap-dp__display{background:#f3f4f6;color:#4b5563;cursor:default}.sap-dp--disabled .sap-dp__btn{opacity:.5;cursor:default}' +
            '.sap-dp__err{display:block;font:600 11.5px/1.3 Inter,sans-serif;color:#b91c1c;margin-top:2px}.sap-dp__err:empty{display:none}' +
            '.sap-dp-back{position:fixed;inset:0;z-index:3500;background:rgba(20,21,22,.18);display:flex;align-items:flex-start;justify-content:center;padding-top:150px;box-sizing:border-box}' +
            '.sap-dp-dlg{width:296px;background:#fff;border-radius:10px;box-shadow:0 24px 70px rgba(20,21,22,.30);overflow:hidden;font-family:Inter,sans-serif}' +
            '.sap-dp-dlg__head{padding:8px 10px;border-bottom:1px solid #e6e8eb;display:flex;flex-direction:column;gap:1px}' +
            '.sap-dp-dlg__head h2{margin:0;font-size:13px;font-weight:800;color:#17191c}.sap-dp-dlg__head span{font-size:11px;color:#6b7280}' +
            '.sap-dp-dlg__nav{display:flex;align-items:center;gap:4px;padding:6px 10px 4px}.sap-dp-dlg__nav b{flex:1;text-align:center;font-size:13px;font-weight:700;color:#17191c;text-transform:capitalize}' +
            '.sap-dp-dlg__arrow{width:26px;height:24px;border:1px solid #d4d7dc;border-radius:5px;background:#fff;color:#374151;font:700 14px Inter,sans-serif;cursor:pointer;padding:0;line-height:1}' +
            '.sap-dp-dlg__arrow:hover{border-color:#f97316;color:#c2410c}' +
            '.sap-dp-dlg__dow{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:2px;padding:0 10px 2px;font-size:10.5px;font-weight:700;color:#6b7280;text-align:center}' +
            '.sap-dp-dlg__grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:2px;padding:0 10px 6px;outline:none}' +
            '.sap-dp-dlg__grid:focus-visible{box-shadow:inset 0 0 0 2px #fdba74}' +
            '.sap-dp-day{height:26px;border:1px solid transparent;background:#fff;color:#17191c;font:500 12px Inter,sans-serif;border-radius:4px;cursor:pointer;padding:0;font-variant-numeric:tabular-nums}' +
            '.sap-dp-day.is-out{color:#9ca3af}.sap-dp-day.is-today{background:#fff4ec;color:#c2410c;font-weight:700;border-color:#f97316}' +
            '.sap-dp-day.is-act{background:#ffedd5;border-color:#fdba74}.sap-dp-day.is-sel{background:#ff6213;border-color:#ff6213;color:#fff;font-weight:700}' +
            '.sap-dp-day.is-dis{color:#c4c8ce;cursor:not-allowed}.sap-dp-day.is-dis:not(.is-out){text-decoration:line-through}.sap-dp-day:not([disabled]):not(.is-sel):hover{background:#fff4ec;color:#c2410c}' +
            '.sap-dp-dlg__quick{display:flex;gap:4px;padding:6px 10px;border-top:1px solid #eef0f2;flex-wrap:wrap}.sap-dp-dlg__quick[hidden]{display:none}' +
            '.sap-dp-chip{height:22px;border:1px solid #d4d7dc;background:#fff;color:#374151;border-radius:999px;font:600 11px Inter,sans-serif;padding:0 8px;cursor:pointer;white-space:nowrap}' +
            '.sap-dp-chip.is-on{border-color:#f97316;background:#ffedd5;color:#c2410c}.sap-dp-chip[disabled]{opacity:.45;cursor:not-allowed}' +
            '.sap-dp-dlg__foot{padding:7px 10px;border-top:1px solid #e6e8eb;display:flex;align-items:center;gap:6px}' +
            '.sap-dp-dlg__foot span{flex:1;min-width:0;font-size:11px;color:#4b5563;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-align:right}' +
            '.sap-dp-dlg__today,.sap-dp-dlg__clear{height:26px;border-radius:6px;font:600 12px Inter,sans-serif;padding:0 10px;cursor:pointer}' +
            '.sap-dp-dlg__today{border:1px solid #f97316;background:#fff4ec;color:#c2410c;font-weight:700}.sap-dp-dlg__today[disabled]{opacity:.45;cursor:not-allowed}' +
            '.sap-dp-dlg__clear{border:1px solid #f5c2c2;background:#fff;color:#b91c1c}.sap-dp-dlg__clear:hover{background:#fff5f5}' +
            '.sap-dp-dlg button:focus-visible{outline:2px solid #c2410c;outline-offset:1px}';
        var st = document.createElement('style');
        st.id = 'sap-dp-css';
        st.textContent = css;
        (document.head || document.documentElement).appendChild(st);
    })();

    function resolveBound(v, T) { return v === 'today' ? T : (isIso(v) ? v : ''); }

    /** Calendario. o: {title, sub, value, min, max, minToday, today, onSelect(iso|''), onClose, quick, extraQuick, noClear} */
    function open(o) {
        o = o || {};
        if (current) current.close();
        var T = o.today && isIso(o.today) ? o.today : today();
        var min = resolveBound(o.min, T) || (o.minToday ? T : '');
        var max = resolveBound(o.max, T);
        var bad = function (s) { return (!!min && s < min) || (!!max && s > max); };
        var act = isIso(o.value) ? o.value : T;
        if (min && act < min) act = min;
        if (max && act > max) act = max;
        var mon = act.slice(0, 7);
        var prevFocus = document.activeElement;
        var sub = o.sub || ('Hoy: ' + fmt(T) + (min && max ? ' · del ' + fmt(min) + ' al ' + fmt(max) : (min ? (min === T ? ' · desde hoy en adelante' : ' · desde el ' + fmt(min)) : (max ? (max === T ? ' · hasta hoy' : ' · hasta el ' + fmt(max)) : ''))));

        var back = document.createElement('div');
        back.className = 'sap-dp-back';
        back.innerHTML =
            '<section class="sap-dp-dlg" role="dialog" aria-modal="true" aria-labelledby="sap-dp-t">' +
            '<div class="sap-dp-dlg__head"><h2 id="sap-dp-t">' + esc(o.title || 'Fecha') + '</h2><span>' + esc(sub) + '</span></div>' +
            '<div class="sap-dp-dlg__nav">' +
            '<button type="button" class="sap-dp-dlg__arrow" data-dp-prevy aria-label="Año anterior" title="Año anterior (Mayús+RePág)">«</button>' +
            '<button type="button" class="sap-dp-dlg__arrow" data-dp-prev aria-label="Mes anterior" title="Mes anterior (RePág)">‹</button>' +
            '<b aria-live="polite" data-dp-month></b>' +
            '<button type="button" class="sap-dp-dlg__arrow" data-dp-next aria-label="Mes siguiente" title="Mes siguiente (AvPág)">›</button>' +
            '<button type="button" class="sap-dp-dlg__arrow" data-dp-nexty aria-label="Año siguiente" title="Año siguiente (Mayús+AvPág)">»</button></div>' +
            '<div class="sap-dp-dlg__dow" aria-hidden="true"><span>Lu</span><span>Ma</span><span>Mi</span><span>Ju</span><span>Vi</span><span>Sá</span><span>Do</span></div>' +
            '<div class="sap-dp-dlg__grid" role="grid" tabindex="0" data-dp-grid></div>' +
            '<div class="sap-dp-dlg__quick" role="group" aria-label="Atajos" data-dp-quick hidden></div>' +
            '<div class="sap-dp-dlg__foot"><button type="button" class="sap-dp-dlg__today" data-dp-today title="Hoy">Hoy</button>' +
            (o.noClear ? '' : '<button type="button" class="sap-dp-dlg__clear" data-dp-clear title="Borrar la fecha del campo">Borrar</button>') +
            '<span data-dp-sel></span></div>' +
            '</section>';
        document.body.appendChild(back);
        var dlg = back.querySelector('.sap-dp-dlg');
        var grid = back.querySelector('[data-dp-grid]');
        // Atajos opcionales: o.quick reemplaza, o.extraQuick ([[etiqueta, 'aaaa-mm-dd']]) agrega (p. ej. «Catálogo»).
        var quick = (o.quick || []).slice();
        if (o.extraQuick && o.extraQuick.length) quick = o.extraQuick.filter(function (x) { return x && x[1]; }).concat(quick);

        function go(s) { act = s; mon = s.slice(0, 7); paint(); }
        function shift(n) {
            var p = mon.split('-').map(Number);
            var last = new Date(Date.UTC(p[0], p[1] - 1 + n + 1, 0)).getUTCDate();
            var day = Math.min(Number(act.slice(8)), last);
            go(iso(new Date(Date.UTC(p[0], p[1] - 1 + n, day))));
        }
        function paint() {
            var p = mon.split('-').map(Number);
            back.querySelector('[data-dp-month]').textContent = ML[p[1] - 1] + ' ' + p[0];
            grid.setAttribute('aria-label', 'Calendario ' + ML[p[1] - 1] + ' ' + p[0] + ': flechas mueven, RePág/AvPág cambian de mes, Mayús+RePág/AvPág de año, Enter elige, Esc cierra');
            var first = new Date(Date.UTC(p[0], p[1] - 1, 1));
            var start = first.getTime() - ((first.getUTCDay() + 6) % 7) * 864e5;
            var h = '';
            for (var i = 0; i < 42; i++) {
                var s = iso(new Date(start + i * 864e5));
                var inM = s.slice(0, 7) === mon, sel = s === o.value, isAct = s === act, isT = s === T, dis = bad(s);
                var cls = 'sap-dp-day' + (inM ? '' : ' is-out') + (sel ? ' is-sel' : '') + (isAct && !sel ? ' is-act' : '') + (isT ? ' is-today' : '') + (dis ? ' is-dis' : '');
                h += '<button type="button" tabindex="-1" role="gridcell" class="' + cls + '" data-iso="' + s + '"' +
                    ' aria-selected="' + (sel ? 'true' : 'false') + '"' + (dis ? ' disabled aria-disabled="true"' : '') +
                    ' title="' + esc(fmt(s) + (isT ? ' · hoy' : '') + (dis ? ' · fuera del rango permitido' : '')) + '">' + Number(s.slice(8)) + '</button>';
            }
            grid.innerHTML = h;
            var qb = back.querySelector('[data-dp-quick]');
            var q = '';
            quick.forEach(function (x) {
                q += '<button type="button" class="sap-dp-chip' + (x[1] === act ? ' is-on' : '') + '" data-iso="' + x[1] + '" data-dp-chip title="' + esc(fmt(x[1])) + '"' + (bad(x[1]) ? ' disabled' : '') + '>' + esc(x[0]) + '</button>';
            });
            qb.innerHTML = q;
            qb.hidden = !quick.length;
            back.querySelector('[data-dp-sel]').textContent = 'Selección: ' + fmt(act) + ' · Esc cierra';
            back.querySelector('[data-dp-today]').disabled = bad(T);
        }
        var done = false;
        function close() {
            if (done) return; done = true;
            if (back.parentNode) back.parentNode.removeChild(back);
            current = null;
            if (prevFocus && prevFocus.focus) try { prevFocus.focus(); } catch (e) {}
            if (o.onClose) o.onClose();
        }
        function accept(s) {
            if (s && bad(s)) return;
            var cb = o.onSelect;
            close();
            if (cb) cb(s);
        }

        back.addEventListener('mousedown', function (e) { if (e.target === back) close(); });
        back.addEventListener('click', function (e) {
            var t = e.target.closest('button');
            if (!t || t.disabled) return;
            if (t.hasAttribute('data-dp-prev')) shift(-1);
            else if (t.hasAttribute('data-dp-next')) shift(1);
            else if (t.hasAttribute('data-dp-prevy')) shift(-12);
            else if (t.hasAttribute('data-dp-nexty')) shift(12);
            else if (t.hasAttribute('data-dp-today')) accept(T);
            else if (t.hasAttribute('data-dp-clear')) accept('');
            else if (t.getAttribute('data-iso')) accept(t.getAttribute('data-iso'));
        });
        dlg.addEventListener('keydown', function (e) {
            var k = e.key;
            var mv = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[k];
            e.stopPropagation();
            if (mv && e.target === grid) { e.preventDefault(); go(add(act, mv)); return; }
            if (k === 'PageUp' || k === 'PageDown') { e.preventDefault(); shift((k === 'PageUp' ? -1 : 1) * (e.shiftKey ? 12 : 1)); return; }
            if (k === 'Home' && e.target === grid) { e.preventDefault(); go(T); return; }
            if (k === 'Enter' && (e.target === grid || e.target.classList.contains('sap-dp-day'))) { e.preventDefault(); if (!bad(act)) accept(act); return; }
            if (k === 'Escape') { e.preventDefault(); close(); return; }
            if (k === 'Tab') {
                var f = Array.prototype.slice.call(dlg.querySelectorAll('button:not([disabled]):not([tabindex="-1"]), [tabindex="0"]'));
                if (!f.length) return;
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
                else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
            }
        });
        paint();
        setTimeout(function () { try { grid.focus(); } catch (e) {} }, 30);
        current = { close: close };
        return current;
    }

    // ---------- campos [data-sap-dp] ----------
    function wrap(el) { return typeof el === 'string' ? document.querySelector(el) : el; }
    function hid(w) { return w && (w.__sapDpHidden || w.querySelector('[data-dp-value]')); }
    var nativeVal = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    function rawGet(h) { return nativeVal.get.call(h); }
    function rawSet(h, v) { nativeVal.set.call(h, v); }
    function get(w) { w = wrap(w); var h = hid(w); return h ? rawGet(h) : ''; }
    function label(w) { return w.getAttribute('data-title') || 'Fecha'; }
    function editable(w) { var disp = w.querySelector('[data-dp-display]'); return !!disp && !disp.readOnly; }
    function bounds(w) {
        var T = w.getAttribute('data-today') || today();
        return { T: T, min: resolveBound(w.getAttribute('data-min'), T) || (w.getAttribute('data-min-today') === '1' ? T : ''), max: resolveBound(w.getAttribute('data-max'), T) };
    }
    function errEl(w, make) {
        var sel = w.getAttribute('data-err-target');
        var e = sel ? document.querySelector(sel) : (w.__sapDpErr || null);
        if (!e && make) {
            e = document.createElement('span');
            e.className = 'sap-dp__err';
            e.setAttribute('role', 'alert');
            w.parentNode.insertBefore(e, w.nextSibling);
            w.__sapDpErr = e;
        }
        return e;
    }
    function showErr(w, msg) {
        var disp = w.querySelector('[data-dp-display]');
        if (disp) disp.setAttribute('aria-invalid', msg ? 'true' : 'false');
        w.classList.toggle('is-invalid', !!msg);
        w.setAttribute('data-dp-error', msg || '');
        var e = errEl(w, !!msg);
        if (e) e.textContent = msg || '';
    }
    function paintField(w, s) {
        var disp = w.querySelector('[data-dp-display]');
        if (disp) disp.value = fmt(s);
        var btn = w.querySelector('[data-dp-open]');
        if (btn) btn.title = (s ? fmt(s) + ' · ' : '') + 'Abrir calendario · ' + label(w) + ' (F4 o Alt+↓)';
    }
    function set(w, s, silent) {
        w = wrap(w);
        if (!w) return;
        s = isIso(s) ? s : '';
        var h = hid(w);
        var changed = rawGet(h) !== s;
        rawSet(h, s);
        paintField(w, s);
        showErr(w, '');
        if (silent || !changed) return;
        h.dispatchEvent(new Event('input', { bubbles: true }));
        h.dispatchEvent(new Event('change', { bubbles: true }));
        w.dispatchEvent(new CustomEvent('sap:date-change', { bubbles: true, detail: { value: s, name: w.getAttribute('data-name') } }));
    }
    /** Valida el texto escrito. Devuelve el mensaje de error ('' si está bien) y deja el hidden al día. */
    function commit(w, opts) {
        var disp = w.querySelector('[data-dp-display]');
        if (!disp || isDisabled(w)) return '';
        var txt = disp.value, r = parse(txt), b = bounds(w), name = label(w), msg = '';
        if (r.err === 'empty') {
            if (w.getAttribute('data-required') === '1' && (opts && opts.strict || w.__sapDpTouched)) msg = name + ': escribe DD/MM/AAAA o elígela en el calendario (F4).';
            if (get(w) !== '') set(w, ''); else showErr(w, '');
            if (msg) showErr(w, msg);
            return msg;
        }
        if (r.err === 'fmt') msg = name + ': «' + String(txt).trim() + '» no tiene el formato DD/MM/AAAA.';
        else if (r.err === 'nx') msg = name + ': el ' + String(txt).trim() + ' no existe en el calendario.';
        else if (b.min && r.iso < b.min) msg = name + ': no puede ser anterior a ' + (b.min === b.T ? 'hoy (' + fmt(b.T) + ')' : 'el ' + fmt(b.min)) + '.';
        else if (b.max && r.iso > b.max) msg = name + ': no puede ser posterior a ' + (b.max === b.T ? 'hoy (' + fmt(b.T) + ')' : 'el ' + fmt(b.max)) + '.';
        if (msg) {
            var h = hid(w);
            if (rawGet(h) !== '') { rawSet(h, ''); h.dispatchEvent(new Event('change', { bubbles: true })); }
            showErr(w, msg);
            return msg;
        }
        set(w, r.iso);
        return '';
    }
    function isDisabled(w) { return w.classList.contains('sap-dp--disabled'); }
    function openField(w) {
        if (!w || isDisabled(w)) return;
        var b = bounds(w);
        var r = editable(w) ? parse(w.querySelector('[data-dp-display]').value) : { iso: get(w) };
        w.setAttribute('aria-expanded', 'true');
        open({
            title: label(w),
            value: r.iso || get(w),
            min: b.min, max: b.max, today: b.T,
            noClear: w.getAttribute('data-required') === '1' && !editable(w),
            onSelect: function (s) { w.__sapDpTouched = true; set(w, s); if (!s && w.getAttribute('data-required') === '1') commit(w); },
            onClose: function () {
                w.setAttribute('aria-expanded', 'false');
                var disp = w.querySelector('[data-dp-display]');
                if (disp) try { disp.focus(); } catch (e) {}
            }
        });
    }
    function setDisabled(w, on) {
        w = wrap(w);
        if (!w) return;
        w.classList.toggle('sap-dp--disabled', !!on);
        w.querySelectorAll('button, input[data-dp-display]').forEach(function (b) { b.disabled = !!on; });
    }

    /** Valida los campos de fecha dentro de root. Devuelve el primero con error (con el foco) o null. */
    function check(root, focus) {
        var first = null;
        (root || document).querySelectorAll('[data-sap-dp]').forEach(function (w) {
            if (isDisabled(w)) return;
            w.__sapDpTouched = true;
            var msg = editable(w) ? commit(w, { strict: true })
                : (w.getAttribute('data-required') === '1' && !get(w) ? label(w) + ': elígela en el calendario (F4).' : '');
            if (msg && !editable(w)) showErr(w, msg);
            if (msg && !first) first = w;
        });
        if (first && focus !== false) { var disp = first.querySelector('[data-dp-display]'); if (disp) try { disp.focus(); } catch (e) {} }
        return first;
    }

    document.addEventListener('click', function (e) {
        var t = e.target.closest && e.target.closest('[data-sap-dp] [data-dp-open], [data-sap-dp] [data-dp-display][readonly]');
        if (!t) return;
        e.preventDefault();
        openField(t.closest('[data-sap-dp]'));
    });
    document.addEventListener('keydown', function (e) {
        var w = e.target.closest && e.target.closest('[data-sap-dp]');
        if (!w || current || isDisabled(w)) return;
        var onDisp = e.target.hasAttribute && e.target.hasAttribute('data-dp-display');
        var ed = editable(w);
        if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown') || (!ed && e.key === 'Enter' && onDisp)) {
            e.preventDefault(); e.stopPropagation(); openField(w); return;
        }
        if (ed && onDisp && e.key === 'Enter') {
            w.__sapDpTouched = true;
            // Con error no se envía el formulario; bien escrita, Enter sigue su curso (p. ej. aplicar un filtro).
            if (commit(w)) e.preventDefault();
            return;
        }
        if (!ed && (e.key === 'Delete' || e.key === 'Backspace') && onDisp && w.getAttribute('data-required') !== '1') {
            e.preventDefault(); set(w, '');
        }
    });
    // Mientras escribe: solo dígitos y separadores; «/» automático tras día y mes.
    document.addEventListener('input', function (e) {
        var t = e.target;
        if (!t.hasAttribute || !t.hasAttribute('data-dp-display') || t.readOnly) return;
        var v = t.value, clean = v.replace(/[^\d\/.\-]/g, '').replace(/\/{2,}/g, '/');
        if (e.inputType && e.inputType.indexOf('insert') === 0 && /^\d{2}$|^\d{1,2}\/\d{2}$/.test(clean)) clean += '/';
        if (clean !== v) t.value = clean.slice(0, 10);
        var w = t.closest('[data-sap-dp]');
        if (w && w.getAttribute('data-dp-error')) showErr(w, '');
    });
    document.addEventListener('focusout', function (e) {
        var t = e.target;
        if (!t.hasAttribute || !t.hasAttribute('data-dp-display') || t.readOnly) return;
        var w = t.closest('[data-sap-dp]');
        if (!w || current) return;
        w.__sapDpTouched = true;
        commit(w);
    });
    // Un <form> con fechas mal escritas no se envía (los que guardan por JS usan SAP.date.check).
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f || !f.querySelector || !f.querySelector('[data-sap-dp]')) return;
        if (check(f)) { e.preventDefault(); e.stopImmediatePropagation(); }
    }, true);

    // ---------- conversión de input[type=date] / input[data-sap-date] ----------
    function labelFor(inp) {
        if (inp.getAttribute('data-title')) return inp.getAttribute('data-title');
        if (inp.getAttribute('aria-label')) return inp.getAttribute('aria-label');
        var l = (inp.labels && inp.labels[0]) || null;
        if (l) return l.textContent.replace(/\*/g, '').replace(/\s+/g, ' ').trim();
        return inp.getAttribute('placeholder') && !/^\s*dd/i.test(inp.getAttribute('placeholder')) ? inp.getAttribute('placeholder') : 'Fecha';
    }
    function enhance(inp, o) {
        o = o || {};
        if (!inp || inp.__sapDp || inp.hasAttribute('data-dp-value') || inp.hasAttribute('data-dp-display')) return inp && inp.__sapDp;
        if (inp.closest('[data-sap-dp]')) return null;
        var title = o.title || labelFor(inp);
        var w = document.createElement('span');
        w.className = 'sap-dp';
        w.setAttribute('data-sap-dp', '');
        w.setAttribute('data-title', title);
        if (inp.name) w.setAttribute('data-name', inp.name);
        if (inp.required || inp.hasAttribute('data-required')) w.setAttribute('data-required', '1');
        var mn = inp.getAttribute('data-min') || inp.getAttribute('min'), mx = inp.getAttribute('data-max') || inp.getAttribute('max');
        if (mn) w.setAttribute('data-min', mn);
        if (mx) w.setAttribute('data-max', mx);
        if (inp.getAttribute('data-err-target')) w.setAttribute('data-err-target', inp.getAttribute('data-err-target'));
        w.setAttribute('aria-haspopup', 'dialog');
        w.setAttribute('aria-expanded', 'false');
        var cs = inp.style.cssText;

        var disp = document.createElement('input');
        disp.type = 'text';
        // Conserva las clases del input (tamaño y borde de la pantalla) en el visible.
        disp.className = ((inp.className || '') + ' sap-dp__display').trim();
        disp.setAttribute('data-dp-display', '');
        disp.placeholder = 'DD/MM/AAAA';
        disp.maxLength = 10;
        disp.inputMode = 'numeric';
        disp.autocomplete = 'off';
        disp.setAttribute('aria-label', title);
        disp.title = title + ' · DD/MM/AAAA · F4 o Alt+↓ abre el calendario';
        if (cs) disp.style.cssText = cs;
        disp.style.paddingRight = '28px';
        if (inp.id) disp.id = inp.id + '__dp';
        if (inp.readOnly) disp.readOnly = true;

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'sap-dp__btn';
        btn.setAttribute('data-dp-open', '');
        btn.tabIndex = -1;
        btn.setAttribute('aria-label', 'Abrir calendario · ' + title + ' (F4)');
        btn.innerHTML = CAL_ICON;

        var disabled = inp.disabled;
        if (disabled) inp.setAttribute('data-dp-was-disabled', '');
        var val = rawGet(inp);
        var lbls = inp.labels ? Array.prototype.slice.call(inp.labels) : [];
        inp.parentNode.insertBefore(w, inp);
        w.appendChild(disp);
        w.appendChild(btn);
        w.appendChild(inp);
        inp.required = false;
        inp.removeAttribute('min'); inp.removeAttribute('max');
        inp.type = 'hidden';
        inp.setAttribute('data-dp-value', '');
        w.__sapDpHidden = inp;
        lbls.forEach(function (l) { if (disp.id) l.htmlFor = disp.id; });
        rawSet(inp, isIso(String(val).slice(0, 10)) ? String(val).slice(0, 10) : '');
        paintField(w, rawGet(inp));
        if (disabled) setDisabled(w, true);

        // .value del input original sigue en aaaa-mm-dd y repinta el visible.
        try {
            Object.defineProperty(inp, 'value', {
                configurable: true,
                get: function () { return rawGet(inp); },
                set: function (v) { var s = String(v == null ? '' : v).slice(0, 10); rawSet(inp, isIso(s) ? s : ''); paintField(w, rawGet(inp)); showErr(w, ''); }
            });
        } catch (e) {}
        // disabled por JS (inp.disabled = true) también apaga el visible.
        if (window.MutationObserver) new MutationObserver(function () {
            var on = inp.hasAttribute('disabled');
            if (on) inp.setAttribute('data-dp-was-disabled', ''); else inp.removeAttribute('data-dp-was-disabled');
            if (on !== isDisabled(w)) setDisabled(w, on);
        }).observe(inp, { attributes: true, attributeFilter: ['disabled'] });
        inp.focus = function () { try { disp.focus(); } catch (e) {} };

        var api = { el: w, input: inp, display: disp, open: function () { openField(w); }, set: function (s, silent) { set(w, s, silent); }, get: function () { return get(w); }, check: function () { return !check(w, false); } };
        inp.__sapDp = api;
        w.__sapDp = api;
        return api;
    }
    function autoOn() { return !!document.querySelector('meta[name="sap-dates"][content="1"]'); }
    function enhanceIn(root) {
        root = root || document;
        var sel = autoOn() ? 'input[type="date"], input[data-sap-date]' : 'input[data-sap-date]';
        var list = [];
        if (root.matches && root.matches(sel)) list.push(root);
        if (root.querySelectorAll) list = list.concat(Array.prototype.slice.call(root.querySelectorAll(sel)));
        list.forEach(function (inp) {
            if (inp.hasAttribute('data-no-sap-date') || inp.closest('[data-no-sap-date]') || inp.type === 'hidden') return;
            enhance(inp);
        });
    }
    function boot() {
        enhanceIn(document);
        if (window.MutationObserver && document.body) new MutationObserver(function (ms) {
            ms.forEach(function (m) { Array.prototype.forEach.call(m.addedNodes, function (n) { if (n.nodeType === 1) enhanceIn(n); }); });
        }).observe(document.body, { childList: true, subtree: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();

    SAP.datepicker = { v2: true, open: open, set: set, get: get, format: fmt, setDisabled: setDisabled, today: today, isIso: isIso, add: add, openField: openField };
    SAP.date = { format: format, parse: parse, isIso: isIso, today: today, add: add, open: open, set: set, get: get, check: check, enhance: enhance, enhanceIn: enhanceIn, setDisabled: setDisabled };
})();
