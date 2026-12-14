/*
 * Pedido en modo ver (objeto de solo lectura) — Pedidos v2 · PedidoVer.dc.html.
 * - Pestañas en el cliente con ?tab= en la URL (history.replaceState) y ←/→/Inicio/Fin en la lista.
 * - Mosaicos de «Datos clave» y el ícono PED → su pestaña.
 * - Acciones: Registrar entrega… (diálogo; POST por posición a urls.delivery), Cambiar estado (diálogo; POST urls.status),
 *   Generar servicio (POST urls.service → crea la orden de servicio técnico o devuelve la existente; recarga en la
 *   pestaña Servicio técnico), Actualizar, Imprimir. Sin endpoint, Registrar entrega / Cambiar estado abren la edición (urls.edit).
 * Depende de sap-shell.js (window.SAP: status, dialog, fetchJson). Configuración: window.SAP_ORDER_VER.
 */
(function () {
    'use strict';
    if (window.SAP_ORDER_VER_UI) return;

    var C = window.SAP_ORDER_VER || {};
    var U = C.urls || {};
    var root = document.getElementById('ovRoot');
    if (!root) return;

    var FLASH_KEY = 'sapOrderVerFlash';

    function say(text, tone) { if (window.SAP && SAP.status) SAP.status(text, tone || 'info', { timeout: 6000 }); }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function tabs() { return Array.prototype.slice.call(document.querySelectorAll('[data-ov-tab]')); }
    function labelOf(key) {
        var t = (C.tabs || []).filter(function (x) { return x.key === key; })[0];
        return t ? t.label : key;
    }

    // ---------- Pestañas ----------
    function setTab(key, opts) {
        opts = opts || {};
        var found = false;
        tabs().forEach(function (b) {
            var on = b.getAttribute('data-ov-tab') === key;
            if (on) found = true;
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            b.tabIndex = on ? 0 : -1;
            if (on && opts.focus) b.focus();
        });
        if (!found) return;
        Array.prototype.forEach.call(root.querySelectorAll('[data-ov-panel]'), function (p) {
            p.hidden = p.getAttribute('data-ov-panel') !== key;
        });
        try {
            var u = new URL(window.location.href);
            u.searchParams.set('tab', key);
            history.replaceState(history.state, '', u.toString());
        } catch (e) { /* URL no disponible: solo cambia la vista */ }
        if (window.SAP && SAP.statusMeta) SAP.statusMeta('Modo ver · ?tab=' + key);
        if (!opts.silent) say('Pestaña: ' + labelOf(key), 'info');
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest) return;
        var t = e.target.closest('[data-ov-tab]');
        if (t) { e.preventDefault(); setTab(t.getAttribute('data-ov-tab')); return; }
        var g = e.target.closest('[data-ov-goto]');
        if (g) {
            e.preventDefault();
            setTab(g.getAttribute('data-ov-goto'));
            var bar = document.querySelector('.ov-tabsrow');
            if (bar && bar.scrollIntoView) bar.scrollIntoView({ block: 'nearest' });
            return;
        }
        var d = e.target.closest('[data-ov-delivery]');
        if (d && !d.disabled) { e.preventDefault(); openDelivery(); return; }
        var sv = e.target.closest('[data-ov-service]');
        if (sv && !sv.disabled) { e.preventDefault(); generateService(); }
    });

    // ---------- «Generar servicio» ----------
    var svcBusy = false;
    function generateService() {
        if (!C.canEdit || !U.service || !(window.SAP && SAP.fetchJson)) { say('Generar servicio no está disponible', 'warn'); return; }
        if (svcBusy) return;
        svcBusy = true;
        say('Generando servicio técnico…', 'info');
        SAP.fetchJson(U.service, { method: 'POST', body: {} }).then(function (res) {
            svcBusy = false;
            var d = res.data || {};
            if (res.ok && d.ok !== false) {
                try { sessionStorage.setItem(FLASH_KEY, JSON.stringify({ id: C.id, msg: d.message || 'Servicio técnico generado', tone: d.created === false ? 'warn' : 'ok' })); } catch (x) { /* sin almacenamiento */ }
                try {
                    var u = new URL(window.location.href);
                    u.searchParams.set('tab', 'servicio');
                    window.location.href = u.toString();
                } catch (x2) { window.location.reload(); }
                return;
            }
            say(errText(res, 'No se pudo generar el servicio técnico.'), 'bad');
        }, function () {
            svcBusy = false;
            say('Sin conexión: no se pudo generar el servicio técnico.', 'bad');
        });
    }

    document.addEventListener('keydown', function (e) {
        var t = e.target.closest && e.target.closest('[data-ov-tab]');
        if (!t) return;
        var list = tabs();
        var i = list.indexOf(t);
        var n = null;
        if (e.key === 'ArrowRight') n = (i + 1) % list.length;
        else if (e.key === 'ArrowLeft') n = (i - 1 + list.length) % list.length;
        else if (e.key === 'Home') n = 0;
        else if (e.key === 'End') n = list.length - 1;
        if (n === null) return;
        e.preventDefault();
        setTab(list[n].getAttribute('data-ov-tab'), { focus: true });
    });

    // ---------- Utilidades de fecha ----------
    var MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function isoOf(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function todayIso() { return /^\d{4}-\d{2}-\d{2}$/.test(String(C.today || '')) ? C.today : isoOf(new Date()); }
    function addDays(iso, n) {
        var p = iso.split('-');
        var d = new Date(+p[0], +p[1] - 1, +p[2], 12, 0, 0);
        d.setDate(d.getDate() + n);
        return isoOf(d);
    }
    function slash(iso) { var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; }
    function nice(iso) { var p = String(iso || '').split('-'); return p.length === 3 ? p[2] + ' ' + MES[+p[1] - 1] + ' ' + p[0] : ''; }
    /** dd/mm/aaaa, d-m-aa o aaaa-mm-dd → Y-m-d (o null). */
    function parseDate(t) {
        var s = String(t || '').trim();
        var m = s.match(/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2}|\d{4})$/);
        if (m) {
            var y = m[3].length === 2 ? 2000 + (+m[3]) : +m[3];
            var d = new Date(y, +m[2] - 1, +m[1], 12, 0, 0);
            if (d.getMonth() !== +m[2] - 1 || d.getDate() !== +m[1]) return null;
            return isoOf(d);
        }
        m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) return null;
        var d2 = new Date(+m[1], +m[2] - 1, +m[3], 12, 0, 0);
        return d2.getMonth() === +m[2] - 1 ? s : null;
    }
    function fmtQty(n) { n = Number(n) || 0; return Math.round(n) === n ? String(n) : n.toFixed(2); }

    /** Texto de error de una respuesta {message, errors{campo:[..]}}. */
    function errText(res, fallback) {
        var d = (res && res.data) || {};
        var parts = [];
        if (d.errors && typeof d.errors === 'object') {
            Object.keys(d.errors).forEach(function (k) {
                var v = d.errors[k];
                (Array.isArray(v) ? v : [v]).forEach(function (x) { if (x && parts.indexOf(String(x)) === -1) parts.push(String(x)); });
            });
        }
        if (parts.length) return parts.join(' ');
        if (d.message && typeof d.message === 'string' && d.message.length < 400) return d.message;
        if (res && res.status === 409) return 'El pedido cambió mientras lo veías. Actualiza la pantalla e intenta de nuevo.';
        if (res && res.status === 403) return 'No tienes permiso para esta acción.';
        return fallback;
    }

    function reloadWith(msg, tone) {
        try { sessionStorage.setItem(FLASH_KEY, JSON.stringify({ id: C.id, msg: msg, tone: tone || 'ok' })); } catch (e) { /* sin almacenamiento */ }
        window.location.reload();
    }
    function goEdit(why) {
        if (U.edit) { window.location.href = U.edit; return; }
        say(why || 'Esta acción no está disponible', 'warn');
    }

    // ---------- Diálogo «Registrar entrega» ----------
    function openDelivery() {
        if (!C.canEdit) { say('No tienes permiso para registrar entregas', 'warn'); return; }
        if (!C.canRegister) {
            say(C.cancelled ? 'Registrar entrega: el pedido está cancelado' : 'Registrar entrega: no hay material pendiente', 'warn');
            return;
        }
        if (!U.delivery || !(window.SAP && SAP.dialog && SAP.fetchJson)) { goEdit('Registrar entrega no está disponible'); return; }
        var items = (C.pending || []).filter(function (i) { return i && i.id != null && Number(i.pending) > 0; });
        if (!items.length) { say('Registrar entrega: no hay material pendiente', 'warn'); return; }

        var today = todayIso();
        var yest = addDays(today, -1);
        var rowsHtml = items.map(function (it) {
            var id = 'ov-dq-' + it.id;
            return '<div class="ov-alv__row ov-cols-dlv" role="row" data-item="' + esc(it.id) + '">' +
                '<b class="ov-c r" role="cell">' + esc(it.pos) + '</b>' +
                '<span class="ov-c mono" role="cell" title="' + esc(it.sku) + '">' + esc(it.sku || '—') + '</span>' +
                '<span class="ov-c" role="cell" title="' + esc(it.name) + '">' + esc(it.name || '—') + '</span>' +
                '<span class="ov-c r" role="cell">' + esc(fmtQty(it.ordered)) + '</span>' +
                '<span class="ov-c r" role="cell">' + esc(fmtQty(it.delivered)) + '</span>' +
                '<b class="ov-c r warn" role="cell">' + esc(fmtQty(it.pending)) + '</b>' +
                '<span class="ov-dlg__qty" role="cell"><input id="' + id + '" class="ov-in is-num" inputmode="numeric" autocomplete="off" value="' + esc(fmtQty(it.pending)) + '"' +
                ' aria-label="Cantidad a entregar de la pos. ' + esc(it.pos) + '" title="Máximo ' + esc(fmtQty(it.pending)) + ' (pendiente)"><span class="ov-sub">' + esc(it.unit) + '</span></span>' +
                '</div>';
        }).join('');

        var box = document.createElement('div');
        box.className = 'ov-dlg';
        box.innerHTML =
            '<div class="ov-dlg__sub">' + esc(C.number || '') + ' · Cantidad a entregar ≤ pendiente de cada posición</div>' +
            '<div class="ov-dlg__grid">' +
            '<div class="ov-dlg__fld"><label for="ov-dl-date">Fecha <span class="req" aria-hidden="true">*</span></label>' +
            '<span class="ov-dlg__line"><input id="ov-dl-date" class="ov-in" placeholder="dd/mm/aaaa" autocomplete="off" value="' + esc(slash(today)) + '" style="width: 120px;">' +
            '<button type="button" class="ov-chipbtn" data-d="' + today + '">Hoy</button><button type="button" class="ov-chipbtn" data-d="' + yest + '">Ayer</button></span></div>' +
            '<div class="ov-dlg__fld"><label for="ov-dl-rem">Remisión</label><input id="ov-dl-rem" class="ov-in" maxlength="40" autocomplete="off" placeholder="Ej. REM-2026-0312"></div>' +
            '</div>' +
            '<div class="ov-alv" role="table" aria-label="Partidas a entregar">' +
            '<div class="ov-alv__hd ov-cols-dlv" role="row"><span class="ov-c r">Pos</span><span class="ov-c">Material</span><span class="ov-c">Descripción</span>' +
            '<span class="ov-c r">Pedida</span><span class="ov-c r">Entregada</span><span class="ov-c r">Pendiente</span><span class="ov-c r">A entregar</span></div>' +
            rowsHtml + '</div>' +
            '<div class="ov-dlg__err" role="alert" hidden></div>' +
            '<span class="ov-dlg__hint">Se registra al momento, posición por posición. El estado se recalcula: Parcialmente entregado o Entregado. Enter registra · Esc cancela.</span>';

        var dateIn = box.querySelector('#ov-dl-date');
        var remIn = box.querySelector('#ov-dl-rem');
        var errBox = box.querySelector('.ov-dlg__err');
        var tried = false;
        var busy = false;

        function syncChips() {
            var iso = parseDate(dateIn.value);
            Array.prototype.forEach.call(box.querySelectorAll('.ov-chipbtn'), function (b) {
                b.classList.toggle('is-on', b.getAttribute('data-d') === iso);
            });
        }
        function validate() {
            var errs = [];
            var iso = parseDate(dateIn.value);
            var dErr = !iso ? 'Escribe la fecha de entrega (dd/mm/aaaa).' : (iso > today ? 'La fecha de entrega no puede ser futura.' : '');
            if (dErr) errs.push(dErr);
            dateIn.setAttribute('aria-invalid', tried && dErr ? 'true' : 'false');
            var lines = [];
            var anyBad = false;
            items.forEach(function (it) {
                var inp = box.querySelector('#ov-dq-' + it.id);
                var raw = String(inp.value || '').trim().replace(',', '.');
                var q = raw === '' ? 0 : Number(raw);
                var e = '';
                if (!isFinite(q) || q < 0 || Math.round(q) !== q) e = 'Pos. ' + it.pos + ': escribe una cantidad entera.';
                else if (q > Number(it.pending)) e = 'Pos. ' + it.pos + ': la cantidad (' + q + ') no puede ser mayor al pendiente (' + fmtQty(it.pending) + ').';
                if (e) { errs.push(e); anyBad = true; }
                inp.setAttribute('aria-invalid', tried && e ? 'true' : 'false');
                if (!e && q > 0) lines.push({ it: it, q: q });
            });
            if (!anyBad && !lines.length) errs.push('Indica al menos una cantidad a entregar.');
            errBox.hidden = !(tried && errs.length);
            errBox.textContent = tried ? errs.join(' ') : '';
            return { ok: !errs.length, iso: iso, lines: lines };
        }

        box.addEventListener('input', function () { syncChips(); if (tried) validate(); });
        box.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('.ov-chipbtn');
            if (!b) return;
            e.preventDefault();
            dateIn.value = slash(b.getAttribute('data-d'));
            syncChips();
            if (tried) validate();
        });
        syncChips();

        function save(handle) {
            if (busy) return false;
            tried = true;
            var v = validate();
            if (!v.ok) {
                var bad = box.querySelector('[aria-invalid="true"]');
                if (bad) bad.focus();
                return false;
            }
            busy = true;
            var rem = String(remIn.value || '').trim();
            var done = [];
            var i = 0;
            say('Registrando entrega…', 'info');
            return new Promise(function (resolve) {
                function next() {
                    if (i >= v.lines.length) {
                        var n = done.reduce(function (a, l) { return a + l.q; }, 0);
                        reloadWith('Entrega registrada' + (rem ? ' · ' + rem : '') + ' · ' + n + (n === 1 ? ' pieza' : ' piezas') +
                            ' · ' + done.map(function (l) { return 'pos. ' + l.it.pos + ': ' + l.q; }).join(', '), 'ok');
                        resolve(false);
                        return;
                    }
                    var l = v.lines[i++];
                    var url = String(U.delivery).replace('__ITEM__', encodeURIComponent(l.it.id));
                    var body = { quantity: l.q, delivered_on: v.iso };
                    if (rem) body.remision = rem;
                    SAP.fetchJson(url, { method: 'POST', body: body }).then(function (res) {
                        if (res.ok && (!res.data || res.data.ok !== false)) { done.push(l); next(); return; }
                        fail(errText(res, 'No se pudo registrar la entrega de la pos. ' + l.it.pos + '.'));
                    }, function () { fail('Sin conexión: no se pudo registrar la entrega de la pos. ' + l.it.pos + '.'); });
                }
                function fail(msg) {
                    busy = false;
                    if (done.length) {
                        // Algo ya quedó registrado: recargar para no mostrar datos viejos.
                        reloadWith('Entrega registrada solo en ' + done.map(function (x) { return 'pos. ' + x.it.pos; }).join(', ') + '. ' + msg, 'warn');
                        resolve(false);
                        return;
                    }
                    errBox.hidden = false;
                    errBox.textContent = msg;
                    say(msg, 'bad');
                    resolve(false);
                }
                next();
            });
        }

        var handle = SAP.dialog.open({
            title: 'Registrar entrega',
            hint: C.number || '',
            content: box,
            width: 760,
            className: 'ov-dialog',
            buttons: [
                { label: 'Cancelar', onClick: function () { return true; } },
                { id: 'ok', label: 'Registrar entrega', primary: true, onClick: save }
            ]
        });
        box.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target && e.target.tagName === 'INPUT') {
                e.preventDefault();
                if (handle && handle.buttons && handle.buttons.ok) handle.buttons.ok.click();
            }
        });
        setTimeout(function () {
            var first = box.querySelector('#ov-dq-' + items[0].id);
            if (first) { first.focus(); if (first.select) first.select(); }
        }, 30);
        say('Registrar entrega · ' + items.length + (items.length === 1 ? ' posición con pendiente' : ' posiciones con pendiente'), 'info');
    }

    // ---------- Diálogo «Cambiar estado» ----------
    function openStatus() {
        if (!C.canEdit) { say('No tienes permiso para cambiar el estado', 'warn'); return; }
        var opts = C.statuses || [];
        if (!U.status || !opts.length || !(window.SAP && SAP.dialog && SAP.fetchJson)) { goEdit('Cambiar estado no está disponible'); return; }
        var cur = (C.status && C.status.label) || '';
        var pick = '';

        var box = document.createElement('div');
        box.className = 'ov-dlg';
        box.innerHTML =
            '<div class="ov-dlg__sub">' + esc(C.number || '') + (cur ? ' · Actual: <b>' + esc(cur) + '</b>' : '') + '</div>' +
            '<div class="ov-opts" role="radiogroup" aria-label="Nuevo estado">' +
            opts.map(function (o) {
                var dis = !!o.disabled;
                var sub = o.why || o.hint || '';
                return '<button type="button" class="ov-opt" role="radio" aria-checked="false" aria-disabled="' + (dis ? 'true' : 'false') + '"' +
                    ' data-key="' + esc(o.key) + '" title="' + esc(sub) + '">' +
                    '<span class="ov-opt__radio" aria-hidden="true"><i></i></span>' +
                    '<span class="ov-opt__n"><i style="background: ' + esc(o.dot || '#9ca3af') + ';"></i>' + esc(o.label) + '</span>' +
                    '<span class="ov-opt__s">' + esc(sub) + '</span></button>';
            }).join('') +
            '</div>' +
            '<div class="ov-dlg__fld" data-why hidden><label for="ov-cs-why">Motivo de la cancelación <span class="req" aria-hidden="true">*</span></label>' +
            '<textarea id="ov-cs-why" class="ov-in" maxlength="1000" placeholder="Ej. el cliente canceló la OC; se reprogramará en enero"></textarea></div>' +
            '<div class="ov-dlg__err" role="alert" hidden></div>' +
            '<span class="ov-dlg__hint">«Parcialmente entregado» y «Entregado» los calcula el sistema con las entregas registradas.</span>';

        var whyBox = box.querySelector('[data-why]');
        var whyIn = box.querySelector('#ov-cs-why');
        var errBox = box.querySelector('.ov-dlg__err');
        var tried = false;

        function optOf(key) { return opts.filter(function (o) { return String(o.key) === String(key); })[0] || null; }
        function needsReason() { var o = optOf(pick); return !!(o && o.needsReason); }
        function errorNow() {
            if (!pick) return 'Elige el nuevo estado.';
            if (needsReason() && !String(whyIn.value || '').trim()) return 'Escribe el motivo de la cancelación.';
            return '';
        }
        function paint() {
            Array.prototype.forEach.call(box.querySelectorAll('.ov-opt'), function (b) {
                b.setAttribute('aria-checked', b.getAttribute('data-key') === pick ? 'true' : 'false');
            });
            whyBox.hidden = !needsReason();
            var e = tried ? errorNow() : '';
            errBox.hidden = !e;
            errBox.textContent = e;
            whyIn.setAttribute('aria-invalid', e && needsReason() ? 'true' : 'false');
            if (handle && handle.buttons && handle.buttons.ok) {
                handle.buttons.ok.textContent = needsReason() ? 'Cancelar pedido' : 'Cambiar estado';
                handle.buttons.ok.classList.toggle('sap-btn--danger', needsReason());
                handle.buttons.ok.classList.toggle('sap-btn--filled', needsReason());
            }
        }
        box.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('.ov-opt');
            if (!b) return;
            e.preventDefault();
            var o = optOf(b.getAttribute('data-key'));
            if (!o) return;
            if (o.disabled) { say(o.label + ': ' + String(o.why || 'no disponible').toLowerCase(), 'info'); return; }
            pick = String(o.key);
            paint();
            if (o.needsReason) setTimeout(function () { whyIn.focus(); }, 0);
        });
        box.addEventListener('input', function () { if (tried) paint(); });

        function save() {
            tried = true;
            var e = errorNow();
            paint();
            if (e) { if (needsReason()) whyIn.focus(); return false; }
            var body = { status: pick };
            var why = String(whyIn.value || '').trim();
            if (needsReason() || why) body.reason = why;
            var to = (optOf(pick) || {}).label || pick;
            say('Cambiando estado…', 'info');
            return SAP.fetchJson(U.status, { method: 'POST', body: body }).then(function (res) {
                if (res.ok && (!res.data || res.data.ok !== false)) {
                    reloadWith((res.data && res.data.message) || ('Estado cambiado · ' + (C.number || '') + ' · ' + (cur ? cur + ' → ' : '') + to), needsReason() ? 'warn' : 'ok');
                    return false;
                }
                var msg = errText(res, 'No se pudo cambiar el estado.');
                errBox.hidden = false;
                errBox.textContent = msg;
                say(msg, 'bad');
                return false;
            }, function () {
                errBox.hidden = false;
                errBox.textContent = 'Sin conexión: no se pudo cambiar el estado.';
                return false;
            });
        }

        var handle = SAP.dialog.open({
            title: 'Cambiar estado',
            hint: C.number || '',
            content: box,
            width: 560,
            className: 'ov-dialog',
            buttons: [
                { label: 'Cancelar', onClick: function () { return true; } },
                { id: 'ok', label: 'Cambiar estado', primary: true, onClick: save }
            ]
        });
        box.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target && e.target.tagName !== 'TEXTAREA' && !(e.target.classList && e.target.classList.contains('ov-opt'))) {
                e.preventDefault();
                if (handle && handle.buttons && handle.buttons.ok) handle.buttons.ok.click();
            }
        });
        var first = box.querySelector('.ov-opt[aria-disabled="false"]');
        if (first) setTimeout(function () { first.focus(); }, 30);
    }

    // ---------- Acciones de la barra ----------
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        switch (id) {
            case 'ov-delivery':
                if (e.preventDefault) e.preventDefault();
                openDelivery();
                break;
            case 'ov-status':
                if (e.preventDefault) e.preventDefault();
                openStatus();
                break;
            case 'ov-service':
                if (e.preventDefault) e.preventDefault();
                generateService();
                break;
            case 'refresh':
                if (e.preventDefault) e.preventDefault();
                window.location.reload();
                break;
            case 'print':
                if (e.preventDefault) e.preventDefault();
                if (U.print) window.open(U.print, '_blank', 'noopener');
                else window.print();
                break;
        }
    });

    // Chip «Solo lectura» junto a la ruta, como en el diseño
    var tpl = document.getElementById('ovReadOnlyChip');
    var crumbs = document.querySelector('.sap-actionbar__crumbs');
    if (tpl && crumbs && !crumbs.querySelector('.ov-ro') && tpl.content) {
        crumbs.insertBefore(tpl.content.cloneNode(true), crumbs.firstChild);
    }

    // Aviso después de recargar (entrega registrada / estado cambiado)
    try {
        var raw = sessionStorage.getItem(FLASH_KEY);
        if (raw) {
            sessionStorage.removeItem(FLASH_KEY);
            var f = JSON.parse(raw);
            if (f && String(f.id) === String(C.id) && f.msg) {
                setTimeout(function () { if (window.SAP && SAP.status) SAP.status(f.msg, f.tone || 'ok', { timeout: 10000 }); }, 0);
            }
        }
    } catch (e2) { /* sin almacenamiento */ }

    if (!window.location.search || window.location.search.indexOf('tab=') === -1) {
        if (window.SAP && SAP.statusMeta) {
            var on = document.querySelector('[data-ov-tab][aria-selected="true"]');
            if (on) SAP.statusMeta('Modo ver · ?tab=' + on.getAttribute('data-ov-tab'));
        }
    }

    window.SAP_ORDER_VER_UI = { setTab: setTab, openDelivery: openDelivery, openStatus: openStatus, generateService: generateService, nice: nice };
})();
