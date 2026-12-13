/*
 * Capa SAP — selector de fecha propio (reemplaza input type="date"), porte del diseño
 * Cotizacion-crear.dc.html (§6 del inventario). Guarda ISO aaaa-mm-dd y muestra «dd mmm aaaa».
 *
 * Marcado (partial admin.quotes-v2.partials.date):
 *   <span class="sap-dp" data-sap-dp data-name="valid_until" data-title="Vigencia" data-min-today="1">
 *     <input type="text" class="sap-dp__display" data-dp-display readonly>
 *     <button type="button" class="sap-dp__btn" data-dp-open></button>
 *     <input type="hidden" name="valid_until" data-dp-value>
 *   </span>
 * Abre con clic, F4, Alt+↓ o Enter; Supr/Retroceso limpia. Al cambiar dispara 'change' en el hidden y
 * 'sap:date-change' {value} en el contenedor (burbujea).
 *
 * API: SAP.datepicker.open({title, value, minToday, today, onSelect(iso)}), .set(el, iso, silent), .get(el),
 *      .format(iso), .setDisabled(el, on), .today().
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    if (SAP.datepicker) return;

    var M = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    var ML = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    function isIso(s) { return /^\d{4}-\d{2}-\d{2}$/.test(String(s || '')); }
    function d(iso) { var p = String(iso).split('-').map(Number); return new Date(Date.UTC(p[0], p[1] - 1, p[2])); }
    function iso(dt) { return dt.toISOString().slice(0, 10); }
    function add(s, n) { return iso(new Date(d(s).getTime() + n * 864e5)); }
    function eom(s) { var x = d(s); return iso(new Date(Date.UTC(x.getUTCFullYear(), x.getUTCMonth() + 1, 0))); }
    function fmt(s) { if (!isIso(s)) return ''; var p = s.split('-'); return p[2] + ' ' + M[Number(p[1]) - 1] + ' ' + p[0]; }
    function localToday() {
        var n = new Date();
        return n.getFullYear() + '-' + (n.getMonth() < 9 ? '0' : '') + (n.getMonth() + 1) + '-' + (n.getDate() < 10 ? '0' : '') + n.getDate();
    }
    function today() { return (window.SAP_TODAY && isIso(window.SAP_TODAY)) ? window.SAP_TODAY : localToday(); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    var current = null; // diálogo abierto

    // Estilos propios (el componente es reutilizable sin hoja aparte). Colores del diseño (sap.css).
    (function injectCss() {
        if (document.getElementById('sap-dp-css')) return;
        var css =
            '.sap-dp{position:relative;display:flex;align-items:center;min-width:0;width:100%}' +
            '.sap-dp__display{width:100%;box-sizing:border-box;height:22px;border:1px solid #c9cdd3;border-radius:3px;padding:0 26px 0 6px;font:400 12px Inter,sans-serif;color:#17191c;background:#fff;cursor:pointer;text-overflow:ellipsis}' +
            '.sap-dp__display:focus{outline:none;border-color:#f97316;box-shadow:0 0 0 2px rgba(249,115,22,.18)}' +
            '.sap-dp__btn{position:absolute;right:1px;top:1px;bottom:1px;width:22px;border:0;border-left:1px solid #e6e8eb;background:#f8f9fa;color:#4b5563;border-radius:0 3px 3px 0;display:flex;align-items:center;justify-content:center;cursor:pointer;padding:0}' +
            '.sap-dp__btn:hover{color:#c2410c;background:#fff4ec}' +
            '.sap-dp--disabled .sap-dp__display{background:#f3f4f6;color:#4b5563;cursor:default}.sap-dp--disabled .sap-dp__btn{opacity:.5;cursor:default}' +
            '.sap-dp-back{position:fixed;inset:0;z-index:3500;background:rgba(20,21,22,.32);display:flex;align-items:flex-start;justify-content:center;padding-top:120px}' +
            '.sap-dp-dlg{width:296px;background:#fff;border-radius:10px;box-shadow:0 24px 70px rgba(20,21,22,.30);overflow:hidden;font-family:Inter,sans-serif}' +
            '.sap-dp-dlg__head{padding:8px 10px;border-bottom:1px solid #e6e8eb;display:flex;flex-direction:column;gap:1px}' +
            '.sap-dp-dlg__head h2{margin:0;font-size:13px;font-weight:800;color:#17191c}.sap-dp-dlg__head span{font-size:11px;color:#6b7280}' +
            '.sap-dp-dlg__nav{display:flex;align-items:center;gap:6px;padding:6px 10px 4px}.sap-dp-dlg__nav b{flex:1;text-align:center;font-size:13px;font-weight:700;color:#17191c;text-transform:capitalize}' +
            '.sap-dp-dlg__arrow{width:26px;height:24px;border:1px solid #d4d7dc;border-radius:5px;background:#fff;color:#374151;font:700 15px Inter,sans-serif;cursor:pointer;padding:0;line-height:1}' +
            '.sap-dp-dlg__arrow:hover{border-color:#f97316;color:#c2410c}' +
            '.sap-dp-dlg__dow{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:2px;padding:0 10px 2px;font-size:10.5px;font-weight:700;color:#6b7280;text-align:center}' +
            '.sap-dp-dlg__grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:2px;padding:0 10px 6px;outline:none}' +
            '.sap-dp-dlg__grid:focus-visible{box-shadow:inset 0 0 0 2px #fdba74}' +
            '.sap-dp-day{height:26px;border:1px solid transparent;background:#fff;color:#17191c;font:500 12px Inter,sans-serif;border-radius:4px;cursor:pointer;padding:0;font-variant-numeric:tabular-nums}' +
            '.sap-dp-day.is-out{color:#9ca3af}.sap-dp-day.is-today{color:#c2410c;font-weight:700;border-color:#f97316}' +
            '.sap-dp-day.is-act{background:#ffedd5;border-color:#fdba74}.sap-dp-day.is-sel{background:#ff6213;border-color:#ff6213;color:#fff;font-weight:700}' +
            '.sap-dp-day.is-dis{color:#c4c8ce;cursor:not-allowed;text-decoration:line-through}.sap-dp-day:not([disabled]):not(.is-sel):hover{background:#fff4ec;color:#c2410c}' +
            '.sap-dp-dlg__quick{display:flex;gap:4px;padding:6px 10px;border-top:1px solid #eef0f2}' +
            '.sap-dp-chip{height:22px;border:1px solid #d4d7dc;background:#fff;color:#374151;border-radius:999px;font:600 11px Inter,sans-serif;padding:0 8px;cursor:pointer;white-space:nowrap}' +
            '.sap-dp-chip.is-on{border-color:#f97316;background:#ffedd5;color:#c2410c}.sap-dp-chip[disabled]{opacity:.45;cursor:not-allowed}' +
            '.sap-dp-dlg__foot{padding:7px 10px;border-top:1px solid #e6e8eb;display:flex;align-items:center;gap:6px}' +
            '.sap-dp-dlg__foot span{flex:1;min-width:0;font-size:11px;color:#4b5563;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}' +
            '.sap-dp-dlg__clear,.sap-dp-dlg__cancel,.sap-dp-dlg__ok{height:28px;border-radius:7px;font:600 12px Inter,sans-serif;padding:0 10px;cursor:pointer}' +
            '.sap-dp-dlg__clear{border:1px solid #f5c2c2;background:#fff;color:#b91c1c}.sap-dp-dlg__clear:hover{background:#fff5f5}' +
            '.sap-dp-dlg__cancel{border:1px solid #d4d7dc;background:#fff;color:#374151}.sap-dp-dlg__cancel:hover{background:#f4f5f7}' +
            '.sap-dp-dlg__ok{border:0;background:#ff6213;color:#fff;font-weight:700;padding:0 12px}.sap-dp-dlg__ok:hover{background:#de4a00}.sap-dp-dlg__ok[disabled]{opacity:.45;cursor:not-allowed}' +
            '.sap-dp-dlg button:focus-visible{outline:2px solid #c2410c;outline-offset:1px}';
        var st = document.createElement('style');
        st.id = 'sap-dp-css';
        st.textContent = css;
        (document.head || document.documentElement).appendChild(st);
    })();

    /** Abre el calendario. o: {title, value, minToday, today, onSelect(iso|''), onClose} */
    function open(o) {
        o = o || {};
        if (current) current.close();
        var T = o.today && isIso(o.today) ? o.today : today();
        var min = o.minToday ? T : '';
        var bad = function (s) { return !!min && s < min; };
        var act = isIso(o.value) ? o.value : T;
        if (min && act < min) act = min;
        var mon = act.slice(0, 7);
        var prevFocus = document.activeElement;

        var back = document.createElement('div');
        back.className = 'sap-dp-back';
        back.innerHTML =
            '<section class="sap-dp-dlg" role="dialog" aria-modal="true" aria-labelledby="sap-dp-t">' +
            '<div class="sap-dp-dlg__head"><h2 id="sap-dp-t">' + esc(o.title || 'Fecha') + '</h2><span>' +
            esc(min ? 'Solo hoy o fechas posteriores · hoy ' + fmt(T) : 'Hoy: ' + fmt(T)) + '</span></div>' +
            '<div class="sap-dp-dlg__nav"><button type="button" class="sap-dp-dlg__arrow" data-dp-prev aria-label="Mes anterior" title="Mes anterior (RePág)">‹</button>' +
            '<b aria-live="polite" data-dp-month></b>' +
            '<button type="button" class="sap-dp-dlg__arrow" data-dp-next aria-label="Mes siguiente" title="Mes siguiente (AvPág)">›</button></div>' +
            '<div class="sap-dp-dlg__dow" aria-hidden="true"><span>Lu</span><span>Ma</span><span>Mi</span><span>Ju</span><span>Vi</span><span>Sá</span><span>Do</span></div>' +
            '<div class="sap-dp-dlg__grid" role="grid" tabindex="0" data-dp-grid></div>' +
            '<div class="sap-dp-dlg__quick" role="group" aria-label="Atajos" data-dp-quick></div>' +
            '<div class="sap-dp-dlg__foot"><button type="button" class="sap-dp-dlg__clear" data-dp-clear>Limpiar</button>' +
            '<span data-dp-sel></span>' +
            '<button type="button" class="sap-dp-dlg__cancel" data-dp-cancel>Cancelar</button>' +
            '<button type="button" class="sap-dp-dlg__ok" data-dp-ok>Aceptar</button></div>' +
            '</section>';
        document.body.appendChild(back);
        var dlg = back.querySelector('.sap-dp-dlg');
        var grid = back.querySelector('[data-dp-grid]');
        // o.quick reemplaza los atajos; o.extraQuick ([[etiqueta, 'aaaa-mm-dd']]) los agrega al principio (p. ej. «Catálogo»).
        var quick = (o.quick || [['Hoy', T], ['+15 días', add(T, 15)], ['+30 días', add(T, 30)], ['Fin de mes', eom(T)]]);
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
            grid.setAttribute('aria-label', 'Calendario ' + ML[p[1] - 1] + ' ' + p[0] + ': flechas mueven, RePág/AvPág cambian de mes, Enter acepta, Esc cancela');
            var first = new Date(Date.UTC(p[0], p[1] - 1, 1));
            var start = first.getTime() - ((first.getUTCDay() + 6) % 7) * 864e5;
            var h = '';
            for (var i = 0; i < 42; i++) {
                var s = iso(new Date(start + i * 864e5));
                var inM = s.slice(0, 7) === mon, sel = s === o.value, isAct = s === act, isT = s === T, dis = bad(s);
                var cls = 'sap-dp-day' + (inM ? '' : ' is-out') + (sel ? ' is-sel' : '') + (isAct && !sel ? ' is-act' : '') + (isT ? ' is-today' : '') + (dis ? ' is-dis' : '');
                h += '<button type="button" tabindex="-1" role="gridcell" class="' + cls + '" data-iso="' + s + '"' +
                    ' aria-selected="' + (sel ? 'true' : 'false') + '"' + (dis ? ' disabled aria-disabled="true"' : '') +
                    ' title="' + esc(fmt(s) + (isT ? ' · hoy' : '') + (dis ? ' · anterior a hoy, no disponible' : '')) + '">' + Number(s.slice(8)) + '</button>';
            }
            grid.innerHTML = h;
            var q = '';
            quick.forEach(function (x) {
                q += '<button type="button" class="sap-dp-chip' + (x[1] === act ? ' is-on' : '') + '" data-iso="' + x[1] + '" title="' + esc(fmt(x[1])) + '"' + (bad(x[1]) ? ' disabled' : '') + '>' + esc(x[0]) + '</button>';
            });
            back.querySelector('[data-dp-quick]').innerHTML = q;
            back.querySelector('[data-dp-sel]').textContent = 'Selección: ' + fmt(act);
            back.querySelector('[data-dp-ok]').disabled = bad(act);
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
            else if (t.hasAttribute('data-dp-clear')) accept('');
            else if (t.hasAttribute('data-dp-cancel')) close();
            else if (t.hasAttribute('data-dp-ok')) accept(act);
            else if (t.getAttribute('data-iso')) { go(t.getAttribute('data-iso')); grid.focus(); }
        });
        back.addEventListener('dblclick', function (e) {
            var t = e.target.closest('.sap-dp-day');
            if (t && !t.disabled) accept(t.getAttribute('data-iso'));
        });
        dlg.addEventListener('keydown', function (e) {
            var k = e.key;
            var mv = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[k];
            e.stopPropagation();
            if (mv && e.target === grid) { e.preventDefault(); go(add(act, mv)); return; }
            if (k === 'PageUp' || k === 'PageDown') { e.preventDefault(); shift(k === 'PageUp' ? -1 : 1); return; }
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
    function get(w) { w = wrap(w); var h = w && w.querySelector('[data-dp-value]'); return h ? h.value : ''; }
    function set(w, s, silent) {
        w = wrap(w);
        if (!w) return;
        s = isIso(s) ? s : '';
        var h = w.querySelector('[data-dp-value]');
        var disp = w.querySelector('[data-dp-display]');
        var changed = h.value !== s;
        h.value = s;
        disp.value = fmt(s);
        var btn = w.querySelector('[data-dp-open]');
        if (btn) btn.title = (s ? fmt(s) + ' · ' : '') + 'Abrir calendario · ' + (w.getAttribute('data-title') || 'Fecha') + ' (F4)';
        if (silent || !changed) return;
        h.dispatchEvent(new Event('change', { bubbles: true }));
        w.dispatchEvent(new CustomEvent('sap:date-change', { bubbles: true, detail: { value: s, name: w.getAttribute('data-name') } }));
    }
    function isDisabled(w) { return w.classList.contains('sap-dp--disabled'); }
    function openField(w) {
        if (!w || isDisabled(w)) return;
        w.setAttribute('aria-expanded', 'true');
        open({
            title: w.getAttribute('data-title') || 'Fecha',
            value: get(w),
            minToday: w.getAttribute('data-min-today') === '1',
            today: w.getAttribute('data-today') || null,
            onSelect: function (s) { set(w, s); },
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

    document.addEventListener('click', function (e) {
        var t = e.target.closest && e.target.closest('[data-sap-dp] [data-dp-open], [data-sap-dp] [data-dp-display]');
        if (!t) return;
        e.preventDefault();
        openField(t.closest('[data-sap-dp]'));
    });
    document.addEventListener('keydown', function (e) {
        var w = e.target.closest && e.target.closest('[data-sap-dp]');
        if (!w || current || isDisabled(w)) return;
        if (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown') || (e.key === 'Enter' && e.target.hasAttribute('data-dp-display'))) {
            e.preventDefault(); e.stopPropagation(); openField(w); return;
        }
        if ((e.key === 'Delete' || e.key === 'Backspace') && e.target.hasAttribute('data-dp-display') && w.getAttribute('data-required') !== '1') {
            e.preventDefault(); set(w, '');
        }
    });

    SAP.datepicker = { open: open, set: set, get: get, format: fmt, setDisabled: setDisabled, today: today, isIso: isIso, add: add, openField: openField };
})();
