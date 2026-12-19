/*
 * Logística v2 — Ficha (Crear / Ver / Editar) de Envíos, Recolecciones y Paqueterías (Logistica-*.dc.html).
 * Configuración en #lgxConfig (FichaController::render de cada módulo):
 *  { mode, id, label, noun, saveUrl, method, indexUrl, showUrl, editUrl, statusUrl, deps, destroy, trackUrl, tabLabels,
 *    requireNote: [estatus], requireMotivo: [estatus], evidenceUrl }
 *  - Crear / Editar: cambios sin guardar (SAP.dirty), Guardar (Ctrl+S) por fetch con el formulario; 422 → errores por
 *    campo (data-fid) con «No se guardó: …», «Ir al error →» y contador rojo en la pestaña; Cancelar (Esc).
 *  - Ver: Editar, Eliminar (SAP.logisticsDelete), Cambiar estatus (pestaña Seguimiento, [data-lgx-status]),
 *    Rastrear, Actualizar, Imprimir, botones [data-lgx-post] (acciones del servidor con confirmación) y subir
 *    evidencia ([data-lgx-upload]).
 *  - Partidas editables ([data-lgx-items]): agregar / quitar filas con la plantilla <template data-lgx-item-tpl>.
 */
(function () {
    'use strict';
    var SAP = window.SAP;
    var cfgEl = document.getElementById('lgxConfig');
    if (!SAP || !cfgEl) return;
    var C = JSON.parse(cfgEl.textContent);
    var root = document.getElementById('lgxRoot');
    var form = document.getElementById('lgxForm');
    var MODE = C.mode, EDITING = MODE !== 'ver';
    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function status(m, t, o) { if (SAP.status) SAP.status(m, t || 'info', o); }
    function flash(msg, tone) { try { sessionStorage.setItem('lgx-flash', JSON.stringify({ msg: msg, tone: tone || 'ok' })); } catch (e) {} }
    function go(url) { if (SAP.dirty) SAP.dirty.set(false); window.location.href = url; }
    function showTab(key) { if (SAP.tabs && key) SAP.tabs.show(key); }
    function firstErr(d) { var e = d && d.errors; return e ? e[Object.keys(e)[0]][0] : (d && d.message) || 'No se pudo completar la acción.'; }

    try {
        var fl = sessionStorage.getItem('lgx-flash');
        if (fl) { sessionStorage.removeItem('lgx-flash'); fl = JSON.parse(fl); if (fl.msg) status(fl.msg, fl.tone || 'ok', { timeout: 9000 }); }
    } catch (e) {}

    // ── Errores por campo ─────────────────────────────────────────────────
    var errs = [];
    function clearErrors() {
        $$('.pyf-fld.is-err', root).forEach(function (f) { f.classList.remove('is-err'); });
        $$('.pyf-fld__msg', root).forEach(function (m) { m.hidden = true; m.textContent = ''; });
        $$('.lgx-terr').forEach(function (b) { b.remove(); });
        $('#lgxErr').hidden = true;
        errs = [];
    }
    function fieldFor(key) {
        var k = String(key).replace(/\.(\d+)\./, '_$1_').replace(/\./g, '_');
        return $('.pyf-fld[data-fid="' + k + '"]', root) || $('.pyf-fld[data-fid="' + String(key).split('.')[0] + '"]', root);
    }
    function showErrors(map) {
        clearErrors();
        Object.keys(map || {}).forEach(function (k) {
            var fld = fieldFor(k);
            var msg = [].concat(map[k])[0];
            errs.push({ key: k, fld: fld, msg: msg });
            if (!fld) return;
            fld.classList.add('is-err');
            var m = fld.querySelector('.pyf-fld__msg');
            if (m) { m.textContent = msg; m.hidden = false; }
        });
        var byTab = {};
        errs.forEach(function (e) { var t = e.fld ? e.fld.getAttribute('data-tab') : null; if (t) byTab[t] = (byTab[t] || 0) + 1; });
        Object.keys(byTab).forEach(function (t) {
            var tab = $('[data-sap-tab="' + t + '"]');
            if (!tab) return;
            var b = document.createElement('span'); b.className = 'pyf-terr lgx-terr'; b.textContent = byTab[t];
            tab.appendChild(b);
        });
        if (!errs.length) return;
        var e0 = errs[0];
        var tabKey = e0.fld ? e0.fld.getAttribute('data-tab') : null;
        $('#lgxErrText').textContent = 'No se guardó: ' + e0.msg + (errs.length > 1 ? ' (y ' + (errs.length - 1) + ' más)' : '') + (tabKey && C.tabLabels && C.tabLabels[tabKey] ? ' · pestaña ' + C.tabLabels[tabKey] : '');
        $('#lgxErr').hidden = false;
        status('No se guardó: ' + e0.msg, 'bad');
    }
    function goError() {
        var e = errs[0];
        if (!e || !e.fld) return;
        showTab(e.fld.getAttribute('data-tab'));
        e.fld.classList.add('is-flash');
        setTimeout(function () { e.fld.classList.remove('is-flash'); }, 900);
        var i = e.fld.querySelector('input:not([type=hidden]),select,textarea,.sap-f4s__disp');
        if (i && i.focus) { try { i.focus(); } catch (er) {} }
    }
    var errGo = $('#lgxErrGo');
    if (errGo) errGo.addEventListener('click', goError);

    // ── Crear / Editar ────────────────────────────────────────────────────
    function requiredCheck() {
        var map = {};
        $$('.pyf-fld[data-req="1"]', form).forEach(function (f) {
            var name = f.getAttribute('data-fid');
            var el = form.querySelector('[name="' + name + '"]');
            if (!el || el.disabled) return;
            if (String(el.value || '').trim() === '') map[name] = [(f.getAttribute('data-label') || name) + ' es obligatorio.'];
        });
        return map;
    }
    var saving = false;
    function save() {
        if (!EDITING || saving) return Promise.resolve(false);
        var pre = requiredCheck();
        if (Object.keys(pre).length) { showErrors(pre); return Promise.resolve(false); }
        var fd = new FormData(form);
        if (C.method && C.method !== 'POST') fd.append('_method', C.method);
        saving = true;
        status('Guardando…', 'info');
        return SAP.fetchJson(C.saveUrl, { method: 'POST', body: fd }).then(function (r) {
            saving = false;
            var d = r.data || {};
            if (r.status === 422) { showErrors(d.errors || { _: [d.message] }); return false; }
            if (!r.ok) { status(firstErr(d), 'bad'); return false; }
            clearErrors();
            flash(d.message || 'Guardado', 'ok');
            go(d.redirect || C.showUrl || C.indexUrl);
            return true;
        }, function () { saving = false; status('No se pudo guardar: revisa tu conexión.', 'bad'); return false; });
    }
    function cancel() { SAP.navigate ? SAP.navigate(C.showUrl || C.indexUrl) : go(C.showUrl || C.indexUrl); }
    if (EDITING) {
        if (SAP.dirty) SAP.dirty.onSave(save);
        form.addEventListener('input', function () { if (SAP.dirty) SAP.dirty.set(true); });
        form.addEventListener('change', function (e) {
            if (SAP.dirty) SAP.dirty.set(true);
            var sw = e.target.closest && e.target.closest('.lgx-switch');
            if (sw) { var t = sw.querySelector('.lgx-switch__t'); t.textContent = e.target.checked ? t.getAttribute('data-on') : t.getAttribute('data-off'); }
        });
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); save(); }
            if (e.key === 'Escape' && !document.querySelector('.sap-backdrop') && !e.defaultPrevented) { cancel(); }
        });
    }

    // ── Partidas editables ────────────────────────────────────────────────
    var items = $('[data-lgx-items]', root);
    if (items && EDITING) {
        var tplEl = $('template[data-lgx-item-tpl]', root);
        var body = items.querySelector('tbody');
        var renum = function () {
            $$('tr[data-item]', body).forEach(function (tr, i) {
                $$('[data-name]', tr).forEach(function (el) { el.name = 'items[' + i + '][' + el.getAttribute('data-name') + ']'; });
                var n = tr.querySelector('[data-item-n]'); if (n) n.textContent = i + 1;
            });
            var cnt = $('[data-items-count]', root); if (cnt) cnt.textContent = $$('tr[data-item]', body).length + ' partidas';
        };
        var addRow = function (v) {
            var frag = tplEl.content.cloneNode(true);
            var tr = frag.querySelector('tr');
            v = v || {};
            $$('[data-name]', tr).forEach(function (el) { var k = el.getAttribute('data-name'); if (v[k] !== undefined && v[k] !== null) el.value = v[k]; });
            body.appendChild(tr);
            renum();
            return tr;
        };
        root.addEventListener('click', function (e) {
            if (e.target.closest('[data-item-add]')) { var tr = addRow(); tr.querySelector('input').focus(); if (SAP.dirty) SAP.dirty.set(true); }
            var rm = e.target.closest('[data-item-del]');
            if (rm) { rm.closest('tr').remove(); renum(); if (SAP.dirty) SAP.dirty.set(true); }
        });
        var load = $('[data-items-load]', root);
        if (load) load.addEventListener('click', function () {
            var sel = form.querySelector('[name="sales_order_id"]');
            var id = sel && sel.value;
            if (!id) { status('Elige primero la requisición de venta.', 'warn'); return; }
            SAP.fetchJson(load.getAttribute('data-url').replace('__ID__', id)).then(function (r) {
                if (!r.ok || !r.data || !r.data.data) { status('No se pudieron cargar las partidas.', 'bad'); return; }
                var p = r.data.data;
                $$('tr[data-item]', body).forEach(function (tr) { var d = tr.querySelector('[data-name="description"]'); if (d && !d.value.trim()) tr.remove(); });
                (p.items.length ? p.items : [{ description: 'Pedido ' + p.order_number, quantity: 1, unit: 'pedido', sales_order_id: p.sales_order_id }]).forEach(addRow);
                var fill = function (n, v) { var el = form.querySelector('[name="' + n + '"]'); if (el && !String(el.value || '').trim() && v) el.value = v; };
                fill('contact_name', p.contact_name); fill('contact_phone', p.contact_phone); fill('address', p.address);
                if (SAP.dirty) SAP.dirty.set(true);
                status('Se cargaron ' + p.items.length + ' partidas pendientes de ' + p.order_number, 'ok');
            });
        });
    }

    // ── Ver: cambiar estatus ──────────────────────────────────────────────
    var stBox = $('[data-lgx-status]', root);
    function changeStatus() {
        if (!stBox || !C.statusUrl) return;
        var v = function (k) { var el = stBox.querySelector('[data-st="' + k + '"]'); return el ? String(el.value || '').trim() : ''; };
        var to = v('status');
        var e = {};
        if ((C.requireMotivo || []).indexOf(to) >= 0 && !v('motivo') && stBox.querySelector('[data-st="motivo"]')) e.st_motivo = ['Para marcar incidencia indica el motivo.'];
        if ((C.requireNote || []).indexOf(to) >= 0 && !v('note')) e.st_note = [C.noteMsg || 'Para marcar incidencia escribe la nota de lo que pasó.'];
        if (Object.keys(e).length) { showErrors(e); return; }
        SAP.fetchJson(C.statusUrl, { method: 'POST', body: { ids: [C.id], status: to, motivo: v('motivo') || null, note: v('note') || null } }).then(function (r) {
            var d = r.data || {};
            if (!r.ok) {
                var m = {}; Object.keys(d.errors || {}).forEach(function (k) { m['st_' + k] = d.errors[k]; });
                if (Object.keys(m).length) showErrors(m); else status(firstErr(d), 'bad');
                return;
            }
            flash(d.message || 'Estatus actualizado', 'ok');
            go(window.location.pathname + '?tab=seguimiento');
        });
    }
    root.addEventListener('click', function (e) {
        if (e.target.closest('[data-lgx-status-go]')) { e.preventDefault(); changeStatus(); }
    });

    // ── Ver: acciones del servidor con confirmación ([data-lgx-post]) y evidencia ──
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-lgx-post]');
        if (!b) return;
        e.preventDefault();
        var run = function () {
            SAP.fetchJson(b.getAttribute('data-lgx-post'), { method: b.getAttribute('data-method') || 'POST', body: {} }).then(function (r) {
                var d = r.data || {};
                if (!r.ok) { status(firstErr(d), 'bad'); return; }
                flash(d.message || 'Listo', 'ok');
                go(d.redirect || window.location.href);
            });
        };
        var q = b.getAttribute('data-confirm');
        if (!q) { run(); return; }
        SAP.confirm({ title: b.getAttribute('data-confirm-title') || '¿Continuar?', message: q, confirmLabel: b.getAttribute('data-confirm-ok') || 'Aceptar', danger: b.hasAttribute('data-danger') })
            .then(function (ok) { if (ok) run(); });
    });
    var up = $('[data-lgx-upload]', root);
    if (up) {
        up.addEventListener('click', function (e) {
            if (!e.target.closest('[data-upload-go]')) return;
            var file = up.querySelector('input[type=file]');
            if (!file.files || !file.files[0]) { status('Elige una foto.', 'warn'); return; }
            var fd = new FormData();
            fd.append('photo', file.files[0]);
            var cap = up.querySelector('[data-upload-caption]');
            if (cap && cap.value.trim()) fd.append('caption', cap.value.trim());
            status('Subiendo foto…', 'info');
            SAP.fetchJson(up.getAttribute('data-url'), { method: 'POST', body: fd }).then(function (r) {
                var d = r.data || {};
                if (!r.ok) { status(firstErr(d), 'bad'); return; }
                flash(d.message || 'Foto agregada', 'ok');
                go(window.location.pathname + '?tab=evidencia');
            });
        });
    }

    // ── Barra SAP ─────────────────────────────────────────────────────────
    function openDelete() {
        if (!SAP.logisticsDelete || !C.id) return;
        SAP.logisticsDelete.open({
            ids: [C.id], deps: C.deps, destroy: C.destroy, noun: C.noun,
            onDone: function (res) {
                if (res && res.alternative) { go(window.location.href); return; }
                flash((C.label || 'Registro') + ' eliminado', 'ok');
                go(C.indexUrl);
            }
        });
    }
    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        switch (id) {
            case 'save': e.preventDefault(); save(); break;
            case 'cancel': e.preventDefault(); cancel(); break;
            case 'delete': e.preventDefault(); openDelete(); break;
            case 'refresh': e.preventDefault(); go(window.location.href); break;
            case 'print': e.preventDefault(); window.print(); break;
            case 'status': e.preventDefault(); showTab('seguimiento'); var s = stBox && stBox.querySelector('select,.sap-f4s__disp'); if (s) try { s.focus(); } catch (er) {} break;
            case 'track': e.preventDefault(); if (C.trackUrl) window.open(C.trackUrl, '_blank', 'noopener'); break;
            case 'test-track': e.preventDefault(); if (C.testTrackUrl) window.open(C.testTrackUrl, '_blank', 'noopener'); else status('Sin URL de rastreo', 'warn'); break;
            case 'mobile': e.preventDefault(); if (C.mobileUrl) go(C.mobileUrl); break;
            case 'route': e.preventDefault(); if (C.routeUrl) go(C.routeUrl); break;
        }
    });
})();
