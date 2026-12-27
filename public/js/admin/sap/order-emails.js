/*
 * Correos de pedidos v2 — ficha: «Vista previa» (con lo que se está escribiendo, en un marco aislado), «Enviar prueba»
 * y botones para insertar los datos automáticos ({{order_number}}, {{total}}…) donde está el cursor.
 */
(function () {
    'use strict';
    var SAP = window.SAP, el = document.getElementById('lgxConfig');
    if (!SAP || !el) return;
    var C = JSON.parse(el.textContent), form = document.getElementById('lgxForm');
    function status(m, t) { SAP.status(m, t || 'info', { timeout: 9000 }); }

    function preview() {
        var fd = new FormData();
        ['subject', 'heading', 'intro', 'template'].forEach(function (n) { var i = form.querySelector('[name="' + n + '"]'); if (i) fd.append(n, i.value); });
        // Como formulario: el fetch de SAP espera JSON y aquí llega el HTML del correo.
        fetch(C.previewUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value, 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(function (html) {
                var f = document.createElement('iframe');
                f.className = 'sto-prev'; f.title = 'Vista previa del correo'; f.setAttribute('sandbox', ''); f.srcdoc = html;
                SAP.dialog.open({ title: 'Vista previa · ' + C.label, content: f, width: 720, hint: 'Pedido de ejemplo', buttons: [{ id: 'close', label: 'Cerrar' }] });
            }).catch(function () { status('No se pudo armar la vista previa.', 'bad'); });
    }
    document.addEventListener('sap:action', function (e) {
        if (e.detail && e.detail.id === 'mail-preview') { e.preventDefault(); preview(); }
    });

    var last = null;
    form.addEventListener('focusin', function (e) { if (/^(subject|heading|intro)$/.test(e.target.name || '')) last = e.target; });
    form.addEventListener('click', function (e) {
        var t = e.target.closest('[data-oe-token]');
        if (t) {
            var i = last || form.querySelector('[name="intro"]');
            i.focus();
            i.setRangeText(t.getAttribute('data-oe-token'), i.selectionStart, i.selectionEnd, 'end');
            i.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        var b = e.target.closest('[data-oe-test]');
        if (!b) return;
        var fld = form.querySelector('.pyf-fld[data-fid="to"]'), msg = fld.querySelector('.pyf-fld__msg');
        b.disabled = true;
        SAP.fetchJson(C.testUrl, { method: 'POST', body: { to: form.querySelector('[name="to"]').value.trim() } }).then(function (r) {
            b.disabled = false;
            var d = r.data || {}, m = d.errors ? d.errors[Object.keys(d.errors)[0]][0] : d.message;
            fld.classList.toggle('is-err', !r.ok);
            msg.hidden = r.ok; msg.textContent = r.ok ? '' : m;
            status(m || (r.ok ? 'Prueba enviada.' : 'No se pudo enviar la prueba.'), r.ok ? 'ok' : 'bad');
        }, function () { b.disabled = false; status('No se pudo enviar la prueba: revisa tu conexión.', 'bad'); });
    });
})();
