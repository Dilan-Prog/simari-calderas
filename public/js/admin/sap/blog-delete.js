/*
 * Blog v2 — diálogo «Eliminar» de la lista y la ficha. Mismo contrato que SAP.logisticsDelete (al que reemplaza en estas
 * pantallas), con los textos de la papelera: aquí nada se borra para siempre.
 */
(function () {
    'use strict';
    var SAP = window.SAP = window.SAP || {};
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function say(m, t) { if (SAP.status) SAP.status(m, t || 'info', { timeout: 9000 }); }

    function open(o) {
        var ids = (o.ids || []).map(Number).filter(Boolean);
        if (!ids.length) return;
        SAP.fetchJson(o.deps, { method: 'POST', body: { ids: ids } }).then(function (res) {
            var d = res.data || {}, items = d.items || [];
            if (!res.ok) { say(d.message || 'No se pudo revisar qué se afecta.', 'bad'); return; }
            if (!items.length) { say('Los artículos ya no existen.', 'warn'); return; }
            var ok = items.filter(function (x) { return !x.blockers.length; });
            if (!ok.length) { say(items.length === 1 ? 'El artículo ya está en la papelera.' : 'Los artículos ya están en la papelera.', 'warn'); return; }
            var one = items.length === 1 ? items[0] : null, done = false;
            var html = '<p class="sap-del__lead">' + (one ? 'Va a la papelera.' : ok.length + (ok.length === 1 ? ' artículo va' : ' artículos van') + ' a la papelera.') + ' ' + esc(d.note) + '</p>';
            if (!one) {
                html += '<ul class="sap-del__list" aria-label="Artículos a eliminar">' + items.map(function (x) {
                    return '<li>' + esc(x.label) + ' <span>· ' + esc(x.meta) + '</span></li>';
                }).join('') + '</ul>';
            }
            var deps = [];
            ok.forEach(function (x) { x.warnings.forEach(function (t) { if (deps.indexOf(t) < 0) deps.push(t); }); });
            if (deps.length) html += '<ul class="sap-del__deps">' + deps.map(function (t) { return '<li class="sap-del__dep"><b>Aviso</b><span>' + esc(t) + '</span></li>'; }).join('') + '</ul>';
            var wrap = document.createElement('div');
            wrap.innerHTML = html;

            function send(url, method, body, result) {
                return SAP.fetchJson(url, { method: method, body: body }).then(function (r) {
                    var rd = r.data || {};
                    if (!r.ok) { say(rd.message || 'No se pudo completar la acción.', 'bad'); return false; }
                    done = true;
                    say(rd.message || 'Listo', 'ok');
                    if (o.onDone) o.onDone(result(rd));
                    return true;
                });
            }
            var alt = d.alternative, buttons = [];
            if (alt) buttons.push({ id: 'alt', label: alt.label, left: true, onClick: function () { return send(alt.url, alt.method, alt.body, function () { return { deleted: [], alternative: true }; }); } });
            buttons.push({ id: 'cancel', label: 'Cancelar' });
            buttons.push({ id: 'ok', label: one ? 'Eliminar' : 'Eliminar (' + ok.length + ')', primary: true, danger: true, onClick: function () {
                return send(o.destroy, 'DELETE', { ids: ok.map(function (x) { return x.id; }) }, function (rd) { return { deleted: rd.deleted || [] }; });
            } });
            var h = SAP.dialog.open({
                title: one ? '¿Eliminar «' + one.label + '»?' : 'Eliminar ' + ok.length + (ok.length === 1 ? ' artículo' : ' artículos'),
                content: wrap, layer: 'confirm', className: 'sap-dialog--delete', buttons: buttons,
                onClose: function () { if (!done) say('No se eliminó nada'); }
            });
            setTimeout(function () { try { h.buttons.ok.focus(); } catch (e) {} }, 20);
        });
    }
    SAP.logisticsDelete = { open: open };
})();
