/*
 * Almacenes v2 — Ficha Ver / Crear / Editar (Logistica-inventory--warehouses.dc.html; motor de pipelines-ficha.js).
 * General: Nombre (obligatorio, único, máx. 100), Ubicación (máx. 255) y Estado (switch Activo / Inactivo).
 * Guardar manda {name, location, is_active} (POST crear / PUT editar); Deshacer / Rehacer por instantáneas;
 * Copiar (Crear ?copiar=), Eliminar (WarehousesDelete con «Desactivar en su lugar») y el menú «Más»
 * (Imprimir, Ubicaciones, Movimientos y Edición masiva del almacén).
 */
(function () {
    'use strict';
    var C = window.WAREHOUSES_FICHA;
    var SAP = window.SAP = window.SAP || {};
    if (!C) return;

    var $ = function (id) { return document.getElementById(id); };
    var hhmm = function () { var d = new Date(); return d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0'); };
    var MODE = C.mode;
    var EDITING = MODE !== 'ver';
    var form = $('wvfForm');
    function fieldBox(k) { return form && form.querySelector('.pvf-f[data-field="' + k + '"]'); }

    // ---------- estado ----------
    var vals = { name: C.values.name || '', location: C.values.location || '', is_active: !!C.values.is_active };
    function read() { return { name: vals.name, location: vals.location, is_active: vals.is_active }; }
    function key(v) { return JSON.stringify([v.name.trim(), v.location.trim(), v.is_active]); }
    function setSwitch(k, on) {
        var b = $('fld-' + k);
        if (!b) return;
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        var l = b.querySelector('[data-sw-label]');
        if (l) l.textContent = on ? b.getAttribute('data-on') : b.getAttribute('data-off');
    }
    function paint() {
        var n = $('fld-name'); if (n && n.value !== vals.name) n.value = vals.name;
        var l = $('fld-location'); if (l && l.value !== vals.location) l.value = vals.location;
        setSwitch('is_active', vals.is_active);
        paintHeader();
    }
    function write(v) { vals = { name: v.name, location: v.location, is_active: v.is_active }; paint(); afterChange(true); }

    function paintHeader() {
        var t = $('wvfHeadTitle'); if (t) t.textContent = vals.name.trim() || 'Nuevo almacén';
        var loc = $('wvfHeadLoc'); if (loc) loc.textContent = vals.location.trim() || '—';
        var pill = $('wvfHeadStatus');
        if (pill) {
            var tn = C.tones[vals.is_active ? 'ok' : 'neu'];
            pill.style.color = tn[0]; pill.style.background = tn[1];
            var d = pill.querySelector('.pvf-pill__dot'); if (d) d.style.background = tn[2];
            var tx = pill.querySelector('[data-text]'); if (tx) tx.textContent = vals.is_active ? 'Activo' : 'Inactivo';
        }
    }

    if (EDITING && form) {
        var nameIn = $('fld-name');
        if (nameIn) nameIn.addEventListener('input', function () { vals.name = nameIn.value; afterChange(); });
        var locIn = $('fld-location');
        if (locIn) locIn.addEventListener('input', function () { vals.location = locIn.value; afterChange(); });
        var sw = $('fld-is_active');
        if (sw) sw.addEventListener('click', function () { vals.is_active = !vals.is_active; setSwitch('is_active', vals.is_active); afterChange(); });
    }

    // ---------- validación (M.validate del diseño) ----------
    var errors = [];
    function validate() {
        var e = [];
        var n = vals.name.trim();
        if (!n) e.push({ k: 'name', tab: 'general', msg: 'El nombre es obligatorio.' });
        else if (n.length > 100) e.push({ k: 'name', tab: 'general', msg: 'El nombre admite máximo 100 caracteres.' });
        if (vals.location.length > 255) e.push({ k: 'location', tab: 'general', msg: 'La ubicación admite máximo 255 caracteres.' });
        return e;
    }
    function paintErrors() {
        if (!form) return;
        form.querySelectorAll('.pvf-f.has-err').forEach(function (f) { f.classList.remove('has-err'); });
        form.querySelectorAll('.pvf-f__msg').forEach(function (m) { m.hidden = true; m.textContent = ''; });
        errors.forEach(function (er) {
            var f = fieldBox(er.k);
            if (!f) return;
            f.classList.add('has-err');
            var m = $('msg-' + er.k);
            if (m) { m.textContent = er.msg; m.hidden = false; }
        });
        var b = document.querySelector('[data-sap-tab="general"] [data-tab-err]');
        if (b) { b.hidden = !errors.length; b.textContent = errors.length || ''; }
        var box = $('wvfErr');
        if (!box) return;
        if (!errors.length) { box.hidden = true; return; }
        $('wvfErrText').textContent = errors.length === 1
            ? 'No se guardó: 1 error en la pestaña General — ' + errors[0].msg
            : 'No se guardó: ' + errors.length + ' errores en General.';
        box.hidden = false;
    }
    function goError() {
        if (!errors.length) return;
        var er = errors[0];
        if (SAP.tabs && SAP.tabs.show) SAP.tabs.show(er.tab);
        var f = fieldBox(er.k);
        if (!f) return;
        f.scrollIntoView({ block: 'center', behavior: 'smooth' });
        var inp = f.querySelector('input:not([type=hidden]),button');
        if (inp) try { inp.focus({ preventScroll: true }); } catch (x) {}
    }
    var goBtn = $('wvfErrGo'); if (goBtn) goBtn.addEventListener('click', goError);

    // ---------- cambios, deshacer / rehacer ----------
    var baseKey = key({ name: C.values.name || '', location: C.values.location || '', is_active: !!C.values.is_active });
    var past = [], future = [], lastSnap = JSON.stringify(read()), tSnap = null;
    function isDirty() { return EDITING && (MODE === 'crear' ? !!vals.name.trim() || !!vals.location.trim() : key(read()) !== baseKey); }
    function afterChange(fromHistory) {
        if (!EDITING) return;
        if (errors.length) { errors = validate(); paintErrors(); }
        paintHeader();
        var d = isDirty();
        if (SAP.dirty) SAP.dirty.set(d);
        var sub = $('wvfEditSub');
        if (sub) sub.textContent = d ? 'Cambios sin guardar · «Guardar» los aplica, «Cancelar» los descarta' : 'Sin cambios todavía · los campos están habilitados';
        if (!fromHistory) {
            clearTimeout(tSnap);
            tSnap = setTimeout(function () {
                var s = JSON.stringify(read());
                if (s !== lastSnap) { past.push(lastSnap); future = []; lastSnap = s; paintHistory(); }
            }, 350);
        }
    }
    function paintHistory() { if (SAP.actions) { SAP.actions.setEnabled('undo', past.length > 0); SAP.actions.setEnabled('redo', future.length > 0); } }
    function undo() { if (!past.length) return; future.push(lastSnap); lastSnap = past.pop(); write(JSON.parse(lastSnap)); paintHistory(); SAP.status('Se deshizo el último cambio', 'info'); }
    function redo() { if (!future.length) return; past.push(lastSnap); lastSnap = future.pop(); write(JSON.parse(lastSnap)); paintHistory(); SAP.status('Se rehízo el cambio', 'info'); }

    // ---------- guardar ----------
    var saving = false;
    function save(opts) {
        opts = opts || {};
        if (saving || !EDITING) return Promise.resolve(false);
        errors = validate();
        paintErrors();
        if (errors.length) { SAP.status('No se guardó: corrige los campos marcados', 'bad'); goError(); return Promise.resolve(false); }
        saving = true;
        SAP.status('Guardando…', 'info');
        var isNew = MODE === 'crear';
        var body = { name: vals.name.trim(), location: vals.location.trim(), is_active: vals.is_active };
        return SAP.fetchJson(isNew ? C.storeUrl : C.updateUrl, { method: isNew ? 'POST' : 'PUT', body: body }).then(function (r) {
            saving = false;
            if (r.status === 422 && r.data) {
                errors = [];
                var other = [];
                Object.keys(r.data.errors || {}).forEach(function (k) {
                    var m = r.data.errors[k][0];
                    if (k === 'name' || k === 'location') errors.push({ k: k, tab: 'general', msg: m });
                    else other.push(m);
                });
                paintErrors();
                if (errors.length) goError();
                SAP.status(other.length ? 'No se guardó: ' + other[0] : 'No se guardó: corrige los campos marcados', 'bad');
                return false;
            }
            if (!r.ok) { SAP.status((r.data && r.data.message) || 'No se pudo guardar el almacén.', 'bad'); return false; }
            var d = r.data;
            if (SAP.dirty) SAP.dirty.set(false);
            if (isNew && opts.another) { location.href = C.createUrl; return true; }
            try { sessionStorage.setItem('wvf-saved', JSON.stringify({ id: d.id, text: (isNew ? 'Almacén creado: «' : 'Almacén guardado: «') + d.label + '» · ' + hhmm() })); } catch (x) {}
            location.href = d.url;
            return true;
        }, function () { saving = false; SAP.status('Sin conexión: no se guardó.', 'bad'); return false; });
    }
    try {
        var saved = JSON.parse(sessionStorage.getItem('wvf-saved') || 'null');
        if (saved && saved.id === C.id) {
            sessionStorage.removeItem('wvf-saved');
            var box = $('wvfOk');
            if (box) { $('wvfOkText').textContent = saved.text; box.hidden = false; }
            setTimeout(function () { SAP.status(saved.text, 'ok'); }, 0);
        }
    } catch (x) {}

    // ---------- salir ----------
    function askLeave() {
        return SAP.confirm({ title: '¿Salir sin guardar?', message: 'Se pierden los cambios del almacén.', confirmLabel: 'Salir sin guardar', cancelLabel: 'Seguir editando', danger: true });
    }
    function leave(url) {
        if (!isDirty()) { location.href = url; return; }
        askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.href = url; } });
    }
    if (EDITING) {
        ['view', 'back', 'search', 'create'].forEach(function (id) {
            document.querySelectorAll('[data-sap-action="' + id + '"][data-sap-href]').forEach(function (b) {
                b.setAttribute('data-wvf-href', b.getAttribute('data-sap-href'));
                b.removeAttribute('data-sap-href');
            });
        });
    }
    function hrefOf(id) { var b = document.querySelector('[data-sap-action="' + id + '"]'); return b && (b.getAttribute('data-wvf-href') || b.getAttribute('data-sap-href')); }

    function openDelete() {
        if (!C.id) return;
        if (!window.WarehousesDelete) { SAP.status('El diálogo Eliminar no está disponible.', 'warn'); return; }
        window.WarehousesDelete.open({
            ids: [C.id],
            onDone: function (res) {
                if (res && res.deleted && res.deleted.length) { location.href = C.listUrl; return; }
                location.reload();
            }
        });
    }

    document.addEventListener('sap:action', function (e) {
        var id = e.detail && e.detail.id;
        var L = C.links || {};
        switch (id) {
            case 'save': save(); break;
            case 'save-new': save({ another: true }); break;
            case 'undo': undo(); break;
            case 'redo': redo(); break;
            case 'cancel': leave(MODE === 'editar' ? C.showUrl : C.listUrl); break;
            case 'back': leave(hrefOf('back') || (MODE === 'editar' ? C.showUrl : C.listUrl)); break;
            case 'view': leave(hrefOf('view') || C.showUrl); break;
            case 'search': leave(hrefOf('search') || C.listUrl); break;
            case 'create': leave(C.createUrl); break;
            case 'copy': if (C.id) location.href = C.createUrl + '?copiar=' + C.id; break;
            case 'refresh': if (isDirty()) askLeave().then(function (ok) { if (ok) { SAP.dirty.set(false); location.reload(); } }); else location.reload(); break;
            case 'print': window.print(); break;
            case 'more':
                var m = e.detail.menuId;
                if (m === 'print') window.print();
                else if (L[m]) location.href = L[m];
                break;
            case 'delete': openDelete(); break;
        }
    });
    if (SAP.dirty && SAP.dirty.onSave) SAP.dirty.onSave(function () { return save(); });
    document.addEventListener('keydown', function (e) {
        if (!EDITING || document.querySelector('.sap-backdrop') || document.querySelector('.pd-back')) return;
        if (e.key === 'Escape') { e.preventDefault(); SAP.actions.trigger('cancel'); }
    });

    // ---------- arranque ----------
    paint();
    paintHistory();
    if (EDITING) afterChange(true);
    if (SAP.statusHint) SAP.statusHint(EDITING ? 'Nombre obligatorio y único · Ubicación opcional · Guardar (Ctrl+S)' : 'Ficha en modo ver · Editar (Ctrl+E) para cambiar datos');
})();
